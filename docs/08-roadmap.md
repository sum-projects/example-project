# Roadmap

Each milestone ends with a green `make qa` and updated docs. Milestones are implemented one at a time, on request.

| # | Milestone | Delivers |
| --- | --- | --- |
| M0 | Documentation and agents | This documentation set, `CLAUDE.md`, agent definitions (done) |
| M1 | Skeleton and tooling | Symfony skeleton, Docker stack, Makefile, coding standard (PHP-CS-Fixer; ECS since [ADR 0024](adr/0024-ecs-runs-the-coding-standard.md)), PHPStan, Deptrac, PHPUnit suites, Infection, CI workflow, `/health` (done) |
| M1b | Platform, buses and messaging | The three buses with their middleware and the part of the shared kernel they need; the outbox, the relay and RabbitMQ; Redis and Elasticsearch; logs, traces, metrics and the Grafana stack. Listed below (done) |
| M2 | Rest of the shared kernel | The identifier base class, `Money` with `Currency`, `Email`, `SalesRepId`, `Clock` (done) |
| M3 | Leads module | `Lead` aggregate with all transitions, commands and queries, persistence, its endpoints in the `Api` channel with problem-details error handling, full test pyramid (done) |
| M4 | Customers module | The integration event contract `LeadConvertedV1` with its name, the queue of `Customers` and the `worker` service that consumes it, `Customer` aggregate, registration on `LeadConvertedV1` (done) |
| M5 | Sales module | `Deal` aggregate, its queue, opening on `LeadConvertedV1`, pipeline endpoints, end-to-end conversion test (done) |
| M6 | Hardening | Production image without development defaults, credentials and encryption for the backing services, stateless authentication, mutation score at threshold across modules (done) |

## What M1b delivers

M1b was added at the user's request, between M1 and M2. It takes the buses from the original M2 and the outbox with its worker from the original M4, and adds services that no milestone had planned.

| Area | Delivers | Was planned for |
| --- | --- | --- |
| Shared kernel | `AggregateRoot`, `DomainEvent`, the failure types, the bus interfaces and the handler markers | M2 |
| Buses | `command.bus`, `query.bus` and `event.bus` with validation, the transaction, domain event dispatch and the read-only transaction; the guards for Q1, Q3 and I3 | M2 |
| Outbox | The outbox and failure tables in the schema `shared`, the wire format and the registry of event names | M4 |
| Broker | RabbitMQ, the exchange, the `relay` service, the setup of the topology, retries and the failure transport | Not planned |
| Platform services | Redis behind `cache.app`; Elasticsearch with its client and no index; `/health` reporting all four backing services | Not planned |
| Observability | JSON logs with trace correlation, traces from the HTTP request to the consumer, the Grafana stack under the `observability` profile | Not planned |
| Tests | Fixtures that stand in for a module; the rollback of tests that write to the database | M3 for the rollback |

What M1b does not deliver, and where it stays:

- The identifier base class, `Money`, `Email`, `SalesRepId` and `Clock` came with M2.
- No integration event, no queue and no consumer came with it: `LeadConvertedV1`, the queue of `Customers` and the `worker` service came with M4, and the queue of `Sales` with M5. The `worker` arrived with the first queue, because a worker without one cannot start.
- No index and no read model in Elasticsearch. The first one belongs to the module that needs it; it came after M5, with the deals list of `Sales`.
- The problem-details listener of the `Api` channel came with M3.

## Delivered ahead of its milestone

The OpenAPI description was planned for M6 and was delivered after M3, at the user's request ([ADR 0025](adr/0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md)): generated from attributes, served at `/api/doc.json`, validated by the channel's tests and fuzzed by `make api-fuzz`. M6 no longer includes it.

## Added after M5

The deals list of `Sales` is read from an Elasticsearch projection, at the user's request and not for a need of the data's size ([ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md)). It brings the first index, the module-private message that feeds it through the outbox ([ADR 0031](adr/0031-module-private-messages-through-the-outbox.md)), the setup of search indexes in the worker (`make search-setup`), the rebuild of the index (`make deals-reindex`), and a fallback to PostgreSQL that keeps the list's contract and Elasticsearch optional. `GET /api/v1/deals/{id}` stays on PostgreSQL.

## M6 in parts

M6 is delivered in four pull requests, each from `master` after the previous one merged: the production image, credentials and encryption for the backing services, stateless authentication, the mutation score per module. All four are done: the production image, configured only by its environment and checked by `make prod-check` ([ADR 0032](adr/0032-production-image-configured-only-by-its-environment.md)); credentials and TLS for the four backing services, in development as in a deployment ([ADR 0033](adr/0033-credentials-and-tls-for-the-backing-services.md)); the `Api` channel authenticated by OIDC access tokens from Keycloak ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)); and the mutation threshold held by every module and the shared kernel on its own, not by their sum ([quality standards](06-quality-standards.md#quality-gate)).

## Order rationale

Tooling comes before code so that the quality gate constrains every line from the first commit.

M1b builds ahead of need, on purpose. The original plan introduced the outbox only with its first consumer, so that it would never be built speculatively, and the project's working mode still says that nothing is added for later. The user set that aside for the platform: this is a showcase, and its modules are to be built on, and traced through, the complete platform from their first commit. The cost is known. The buses have had a production user since M3, the relay, the broker and the worker since M4, Elasticsearch since the deals list that followed M5, and Redis since the authentication of M6, whose key cache it holds. Until a user came, fixtures in the tests stood in for what was missing, and they are what keeps this code honest. The exception and its limits are recorded in [ADR 0012](adr/0012-rabbitmq-behind-the-outbox.md) and [ADR 0014](adr/0014-redis-and-elasticsearch-ahead-of-need.md); the rule holds for everything else.

M2 follows with the value objects the first aggregate needs. Their Doctrine mapping came with M3, when an aggregate first stored them. A lead converted before M4 stayed without a customer and a deal, because the conversion was not published then; nothing catches up on it later. `Leads` is the first module because it is upstream and contains the richest state machine. `Customers` comes before `Sales` because it is the simpler consumer, so the first queue and the `worker` were proven on it.
