---
paths:
  - "src/*/Infrastructure/**"
  - "src/*/config/**"
  - "config/**"
---

# Infrastructure layer and configuration

Digest for these paths. The binding text is `docs/03-architecture.md` ("Persistence", "Module configuration", "Communication between modules") and `docs/05-infrastructure.md`.

- No business rules here. An adapter that needs a rule is missing a port or a domain method: report it instead of adding the rule.
- Doctrine mapping is attributes on the Domain classes (ADR 0036); a module registers its `Domain` directory with the `attribute` driver. Custom DBAL types stay in `Persistence/Type`.
- **B2, invariant.** No foreign key, join or ORM association that reaches another module's tables; identifiers only.
- **B3, B4.** The module's tables live in its own schema, named after the module in snake case. Its migrations live in `Persistence/Migrations`, touch only that schema, and never rely on another module's migration. Generate one with `make migration MODULE=<Module>`, then review it by hand; add the `DROP SCHEMA` that the generated `down()` of a first migration lacks.
- A repository implements the Domain port and nothing more, and never flushes: the command pipeline writes and collects the events. A read model implements the Application read port with DBAL and returns DTOs; it never hydrates an aggregate.
- **B1, invariant.** Within `Infrastructure`, only `Acl/` may name another module, and only its facade and the facade's DTOs. The adapter implements a port owned by this module and translates into this module's types. It does not touch persistence.
- **I3, invariant.** An integration event goes to the outbox inside the command's transaction, on the application's connection. The event bus does this for every integration event; no routing is configured per message.
- **I6.** Events leave the outbox through the relay, which publishes them to the exchange `crm.events`. A consuming module declares one transport in its `config/packages/messenger.yaml`, named after the module in snake case: its queue `crm.<module>`, bound to the exact names of the events it handles, of the quorum type with `x-delivery-limit: -1` (without it the broker silently drops a message at its default limit) and with `confirm_timeout`; copy the template in `docs/05-infrastructure.md`. Its handlers hear that queue and no other. Messages that are given up go to the transport `failed` only; there is no dead-letter exchange.
- **I7.** A publishing module registers the names of its events in a class in `Infrastructure/Messaging/` that implements `IntegrationEventMap`. Nothing on the wire names a PHP class.
- **I8.** A module-private message is named like an integration event and registered in the module's own `IntegrationEventMap`; only the module's own transport binds it. The cache warmup refuses another module binding it.
- **Q7.** No write creates a search index: `shared:search:setup` and the module's rebuild command do. Writes use `require_alias=true`, `version_type=external` and the aggregate's version; a version conflict is success. A recoverable failure (cluster unreachable, timeout, 5xx, 429, missing alias) is retried without limit, capped by the transport's `max_delay`; a refused document is reported without its content. The one-second client serves reads and single writes, `$maintenanceClient` setup and rebuild (ADR 0030).
- No transport sets itself up. Tables come from migrations, and the broker topology from `make messaging-setup` (`shared:messaging:setup`). Never run `messenger:setup-transports` without a transport name.
- **L2, invariant.** Only `Infrastructure` outside `Acl/` may name a client of a backing service: Doctrine, PDO, `Elastic\`, the Redis and AMQP classes, `Symfony\Component\Messenger\` (ADR 0018). A package or extension that brings a new client is added to the list in `docs/03-architecture.md` and to `deptrac.php` in the same change.
- Tracing code lives in `src/Shared/Infrastructure/Telemetry` only; an adapter does not call the OpenTelemetry API itself.
- A module wires itself in `src/<Module>/config/`: `services.yaml` (its `Application`, `Infrastructure` and `UserInterface` classes; not `Domain`, `Contracts` or the migrations), `routes.yaml`, and `packages/*.yaml` for its Doctrine mapping, its migrations path and its queue on the message broker. The application's `config/` imports these by pattern; do not register a module's services or routes there. The file names are exact: any other file (`services.php`, `services_test.yaml`, `packages/test/`) is skipped without an error, so a setting for one environment goes under `when@<env>` inside the file.
- `config/services_test.yaml` and `config/packages/test/` hold only the wiring of test fixtures (ADR 0017). They register nothing from `src/`, and no file under `src/` refers to `tests/`.
- Do not add a dependency, a service or an infrastructure component that the docs do not mention without asking the user.
- The framework's default `http_client` serves only the OIDC discovery and trusts `OIDC_CA_FILE`; any other HTTP user defines a scoped client or its own client, as the Elasticsearch factory and `IdentityProviderHealthCheck` do (ADR 0034).
