# 0030. The deals list is read from an Elasticsearch projection

Status: Accepted (2026-12-12). Deviates from Q4 and Q5, both Defaults, for the list of deals in `Sales`, and adds Q7.

## Context

Q5 keeps reads on the write database until a concrete need justifies a separate read model, and Q4 has a query handler read through DBAL. [ADR 0014](0014-redis-and-elasticsearch-ahead-of-need.md) put Elasticsearch in the stack without an index and left the first one to the module whose read model needs it, with an ADR if it departs from Q5. [ADR 0015](0015-health-reports-every-backing-service.md) left open whether Elasticsearch becomes a required check on the day a module reads from it.

On 2026-12-12 the user decided that `GET /api/v1/deals` reads from an Elasticsearch projection: a showcase of a production-grade read model, not a need the size of the data forces. `GET /api/v1/deals/{id}` stays on PostgreSQL. The public contract of the list (shape, filters, validation, errors, `page` up to 1,000,000, `total`) stays as it is, and changing a deal's value to the value it has stays a no-op without an event.

Open were how a change reaches the index without being lost or invented, in which order writes land, how the index is named, created, evolved and rebuilt, what the list promises about freshness, what happens when Elasticsearch is away, and how `from`/`size` paging meets Elasticsearch's result window of 10,000.

## Decision

**Flow.** Every domain event of `Sales` implements `DealEvent`, which carries the `DealId`. One handler of `DealEvent`, `RequestDealProjection`, publishes the module-private message `DealProjectionDue { dealId }` through `EventBus::publish`, inside the command's transaction, so the message is stored in the outbox if and only if the change committed ([ADR 0031](0031-module-private-messages-through-the-outbox.md)). The relay moves it to `crm.events` under the name `sales.deal_projection_due.v1`, and the queue `crm.sales` is bound to that name. In the worker, `ProjectDeal` reloads the deal's current state from `sales.deal` through DBAL, its version included, and writes it to the index. The message carries no state: whatever the message, the projector writes what the table holds now.

**Ordering and idempotency.** A document is written with `version_type=external` and `version` set to the deal's optimistic-lock version, read in the same statement as its state. Elasticsearch accepts a write only with a higher version than the one it holds, so a repeated message, a late message, two workers racing and a rebuild racing the worker all end with the newest state. A version conflict (409) means the index already holds this state or a newer one and counts as success. A message for a deal that does not exist does nothing.

**Index.** The read and write alias is `crm_<environment>_sales_deals` (`crm_dev_sales_deals`, `crm_test_sales_deals`), with the environment in the name as the cache keys carry it in their prefix. Behind it is one concrete index: `<alias>_v<mapping version>` when the setup created it, `<alias>_v<mapping version>_<YmdHis>` when a rebuild did. The alias is the write index. Settings: one shard, `auto_expand_replicas: 0-1`, `max_result_window: 10000`, and a `lowercase` normalizer. Mapping: `dynamic: strict`, `_meta.mapping_version`, and the fields of `DealView` under the same names. `id`, `customerId` and `ownerId` are `keyword` with the normalizer, because the filters accept a UUID in upper case and PostgreSQL compares UUIDs without regard to case; `stage` is `keyword`; `createdAt` is `date`; `leadId`, `title`, `valueAmount`, `valueCurrency`, `lossReason`, `updatedAt` and `closedAt` are kept in `_source` and not indexed.

**Setup.** No write creates the index: a write targets the alias with `require_alias=true`, so Elasticsearch never auto-creates a dynamically mapped index under the alias's name. The console command `shared:search:setup` (`make search-setup`) runs every module's `SearchIndexSetup`: `Sales` creates its alias and index when the alias is missing, and reports an index whose mapping version is older than the code's as outdated. `SearchIndexSetup::setUp()` returns a `SearchIndexOutcome`: the state (created, up to date, outdated) and the number of documents written.

When the alias is missing, the setup creates `<alias>_v1` without it and fills it at once from `sales.deal`, with external versions, in bulks of 500, using the maintenance client; it then refreshes it, checks its `_meta.mapping_version`, and only then adds the alias. The command prints e.g. `crm_dev_sales_deals: created, filled with 2 documents`. The list never reads a half-filled index: until the alias exists it is served from PostgreSQL, and the projector's writes fail on the missing alias and wait in their retries. A failed fill deletes the new index and rethrows the original failure, even when the deletion fails too. A `<alias>_v1` without the alias, left by a setup that was killed or failed to clean up, is filled again with versioned writes and then given the alias, so the next setup completes it. The list therefore comes back complete after Elasticsearch has lost its data, without a manual rebuild.

The `worker` runs the command after `shared:messaging:setup` and before it consumes. It first waits for Elasticsearch (`curl`, up to 15 tries, each at most 2 seconds followed by a 2-second pause, at most a minute). When Elasticsearch is still away, the setup fails; the worker logs it and starts anyway, because Elasticsearch is optional. The projector retries without limit, and when Elasticsearch returns without an index, its writes fail on the missing alias and the list is served from PostgreSQL until `make search-setup` runs or the worker restarts.

**Evolution and rebuild.** A change to the mapping raises the mapping version and is completed by a rebuild. The console command `sales:deals:reindex` (`make deals-reindex`) of `Sales/UserInterface/Cli`:

1. refuses to start while an index of the alias exists that the alias does not point to, the trace of an unfinished or concurrent rebuild, unless `--discard-unfinished` deletes such indexes first;
2. creates a new index and fills it from `sales.deal`, read in chunks of 500 by identifier, with bulk writes under the same external versions;
3. refreshes it and moves the alias to it in one atomic alias update;
4. writes every deal once more through the alias, versioned, which brings in any change the worker wrote to the old index while the new one was filled;
5. deletes the old index.

The swap re-reads the indexes the alias points to and removes all of them in the same atomic update that adds the new one. The command returns, and prints, the number of deals the fill pass wrote.

A failure during the fill, the refresh, the check of the mapping (`_meta.mapping_version` of the new index must equal the code's, else `DealIndexNotAsCreated`) or the swap deletes the new index and rethrows. A failure after the swap, in the catch-up pass or in the deletion of the old index, leaves the old index and rethrows; the next rebuild then refuses to start without `--discard-unfinished`.

The same command backfills deals that existed before the projection and completes a mapping change; it creates the alias when there is none.

**Failures of the projector.** An Elasticsearch that cannot be reached, does not answer within the client's limit, answers 5xx or 429, or has no alias is a recoverable failure: the message is retried without limit, with a pause that doubles up to one minute (`max_delay` of the transport `sales`), through the delay exchange, so `crm.sales` keeps flowing. Any other refusal is retried three times and then goes to `failed`, as every consumer failure does. A refused document is reported with its status and Elasticsearch's error type only, because a title can carry a person's name.

**Reading.** `ListDeals` keeps its validation. The list is one search: the filters as `term` filters, sorted by `createdAt` and then `id`, both descending, `from`/`size` from the page, and `track_total_hits: true`, so `total` is exact and agrees with the items. Freshness is the time a change needs through the outbox, the relay, the broker, the worker and the index's refresh of one second: the list may show a deal later, or in an older state, than `GET /deals/{id}`. The API document says so.

**Pages beyond the window.** When a page reaches past the 10,000th match, the read model first counts the matches. A page that starts past the last match is empty and carries the `total`, from Elasticsearch, so that `total` can lag. A page that reaches past the 10,000th match (`from + size > 10000`) and lies inside the data is read from PostgreSQL. The contract does not change.

**Fallback.** When Elasticsearch cannot be reached, times out, answers 5xx or 429, or has no alias, the list is read from PostgreSQL by the DBAL read model, and a warning is logged. The contract does not change and the `elasticsearch` check of `/health` stays optional: the API serves every request without it.

**Clients.** The client keeps its limit of one second for the list and for the projector's single writes, so a slow cluster costs a request at most one second before the fallback. Setup and rebuild use a second client, `shared.elasticsearch.maintenance_client`, with a limit of 60 seconds. Both use a node pool that always resurrects the single node, so a node that failed is tried again on the next request, and the transport is set to zero retries after the build (the builder turns a count of 0 into the number of hosts, which would send every request twice): a request is one attempt, bounded by the client's limit.

**Code.** The private message, the document DTO and the ports `DealDocuments` and `DealSearchIndex` live in `Sales/Application/Projection`; the handlers in `Sales/Application/EventHandler`; the Elasticsearch adapters in `Sales/Infrastructure/Search`; the DBAL reads in `Sales/Infrastructure/ReadModel`: `DbalDealReadModel` implements `DealReadModel` only, `DbalDealDocuments` implements `DealDocuments`, and `DealColumns` holds the column SQL they share. `DealReadModel` keeps its two methods: `find` reads PostgreSQL, `list` reads the index and falls back. `sales:deals:reindex` in `Sales/UserInterface/Cli` reaches the index only through the ports `DealSearchIndex` and `DealDocuments`. The alias is the container parameter `sales.deals_index_alias`.

**Rule.** `docs/03-architecture.md` gains Q7, a Default: a projection outside PostgreSQL is fed by a module-private message through the outbox, written idempotently under the aggregate's version, never written by a query, and rebuilt from the module's own tables, which stay the source of truth.

## Consequences

- A change reaches the list exactly when it committed and never otherwise; no phantom document survives a rollback, and no update is lost when a process dies.
- The list lags behind the writes. A client that has just acted reads the deal by its identifier, which is always current.
- `sales.deal` remains the source of truth. Losing the index loses nothing: the list is served from PostgreSQL while the alias is missing, and the next setup (`make search-setup`, or the worker's start) recreates the index and fills it, so the list is complete again without a manual rebuild.
- The worker's start takes up to a minute longer when Elasticsearch is down, and a setup that fails there leaves the index missing until `make search-setup` or a restart.
- Two list implementations exist and must agree: one contract test runs the same cases against both.
- Every command of `Sales` stores one more row in the outbox, and the relay and the worker carry one more message per change.
- The worker now needs Elasticsearch for one of its messages. An outage there delays the projection and nothing else.
- A mapping change is a migration of its own: the change raises the mapping version and the deployment runs the rebuild. Documents with new fields are refused by an index with the old mapping until then.
- Q1 for the index is a review point: the query bus guards PostgreSQL only, and the list never writes to Elasticsearch.
- A rebuild reads `sales.deal` twice. That is accepted at this size; the second pass can later be limited to recently updated deals.

## Alternatives considered

- **Writing to Elasticsearch inside the command's transaction.** Rejected: a rollback leaves a document for a change that never happened, and an outage of an optional service would fail commands.
- **Writing after the commit** (`kernel.terminate`, `DispatchAfterCurrentBus`). Rejected: the write is lost when the process stops in between; ADR 0011 rejected deferring past the commit for the same reason.
- **A public integration event as the trigger.** Rejected by the user's decision for ADR 0031: no other module needs it, and a public name is permanent.
- **A message carrying the full state.** Rejected: domain events do not know the version, the document's schema would travel on the wire, and order would become the message's problem instead of the index's.
- **A dirty-flag table polled by a projector, or change data capture from the write-ahead log.** Rejected: a scheduler or new infrastructure for what the outbox already provides.
- **Internal versioning or `external_gte`.** Rejected: internal versions say nothing about the source's order, and `external_gte` lets equal versions overwrite each other, which Elasticsearch documents as a risk of losing data.
- **The index created by its first write.** Rejected: Elasticsearch would create a dynamically mapped index under the alias's name, and the project creates storage only by explicit setup.
- **A rebuild in place, without a new index.** Kept only as part of the rebuild (its last pass): alone it cannot change a mapping.
- **Writing to old and new index while a rebuild runs.** Rejected: an alias has one write index, and the projector would have to discover the rebuild; the versioned catch-up pass achieves the same.
- **When Elasticsearch is away: answer 503 through a new shared failure type, or 500.** Rejected by the user: the first changes the shared failure types and makes Elasticsearch required for one endpoint, the second reports an outage as a defect.
- **Beyond the window: a 422 with a new code, an empty page with the true total, a larger `max_result_window`, or a `search_after` cursor.** Rejected by the user: the first and the last change the contract, the second hides existing deals, and the third costs memory on every shard for deep pages.
- **Setup creates an empty index and a manual rebuild fills it.** Rejected by the user: after a loss of Elasticsearch data the list would be incomplete, and silently so, until someone ran `make deals-reindex`.
- **Setup creates an empty index flagged `unfilled` in `_meta`, and the list falls back to PostgreSQL until it is filled.** Rejected by the user: a state to keep and to clear, for what filling at creation achieves directly.
- **A queue of its own for the projection.** Rejected by the user: isolation the recoverable retries already give, at the price of a second queue per module, which I6 and the handler wiring do not provide.
