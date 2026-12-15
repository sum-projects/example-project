# Architecture decision records

| # | Decision | Status |
| --- | --- | --- |
| [0001](0001-modular-monolith-with-hexagonal-layers.md) | Modular monolith with hexagonal layers | Accepted; superseded in part by 0006 and 0007 |
| [0002](0002-cqrs-on-symfony-messenger.md) | CQRS on Symfony Messenger with a shared database | Accepted |
| [0003](0003-transactional-outbox-for-integration-events.md) | Transactional outbox for integration events | Accepted; premise refined by 0007, delivery refined by 0012 |
| [0004](0004-doctrine-xml-mapping.md) | Doctrine XML mapping | Superseded by 0036 |
| [0005](0005-application-generated-uuid-v7.md) | Application-generated UUID v7 identifiers | Accepted |
| [0006](0006-delivery-layer-for-client-facing-channels.md) | Delivery layer for client-facing channels | Accepted |
| [0007](0007-contracts-as-the-public-api-of-a-module.md) | Contracts as the public API of a module | Accepted |
| [0008](0008-module-owned-schema-migrations-and-configuration.md) | Module-owned schema, migrations and configuration | Accepted |
| [0009](0009-vendor-free-application-and-contracts.md) | Vendor-free Application and Contracts, with one exception for validation constraints | Accepted |
| [0010](0010-bus-contracts-and-shared-failure-types.md) | Bus contracts and shared failure types | Accepted |
| [0011](0011-middleware-that-enforces-the-write-and-read-rules.md) | Middleware that enforces the write and read rules | Accepted |
| [0012](0012-rabbitmq-behind-the-outbox.md) | RabbitMQ behind the outbox, with a relay and module-owned queues | Accepted; refines 0003 |
| [0013](0013-wire-format-of-integration-events.md) | Wire format and stable names of integration events | Accepted |
| [0014](0014-redis-and-elasticsearch-ahead-of-need.md) | Redis and Elasticsearch in the stack ahead of need | Accepted; Elasticsearch got its first index with 0030; the development security settings are replaced by 0033; Redis got its first user with 0034 |
| [0015](0015-health-reports-every-backing-service.md) | Health reports every backing service and fails only on a required one | Accepted; Elasticsearch stays optional after its first read, by 0030; the optional check `identity_provider` added by 0034 |
| [0016](0016-observability-with-opentelemetry.md) | Observability with OpenTelemetry, instrumented by hand, and a Grafana stack on demand | Accepted |
| [0017](0017-test-only-wiring-in-the-application-configuration.md) | Test-only wiring lives in the application's test configuration | Accepted |
| [0018](0018-only-infrastructure-names-backing-service-clients.md) | Only Infrastructure names the clients of the backing services | Accepted; tightens the dependency rules under L2 with the user's approval |
| [0019](0019-value-objects-of-the-shared-kernel.md) | Value objects of the shared kernel | Accepted; replaced in part by 0034: `SalesRepId` accepts any UUID |
| [0020](0020-unique-index-violations-become-domain-failures.md) | Unique index violations become domain failures | Accepted |
| [0021](0021-money-in-one-jsonb-column.md) | Money in one jsonb column | Accepted |
| [0022](0022-request-mapping-and-problem-details-in-the-api-channel.md) | Request mapping and problem details in the Api channel | Accepted |
| [0023](0023-code-explains-itself-without-comments.md) | Code explains itself, without comments | Accepted |
| [0024](0024-ecs-runs-the-coding-standard.md) | ECS runs the coding standard | Accepted; the `readonly` part of D2 checked by PHPStan since 0035 |
| [0025](0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md) | OpenAPI from attributes, enforced by the channel's tests and by fuzzing | Accepted; the fuzzer verifies TLS by 0033; a bearer security scheme and an authenticated fuzzer by 0034; the classic attributes stay by 0037 |
| [0026](0026-json-replies-through-the-shared-kernel.md) | JSON replies of every HTTP entry point through the shared kernel | Accepted; changes the dependency rules under L2 with the user's approval |
| [0027](0027-uuid-factory-port.md) | A UuidFactory port for identifiers | Accepted; names the generator of 0005 |
| [0028](0028-each-context-owns-the-value-objects-of-its-language.md) | Each context owns the value objects of its language | Accepted |
| [0029](0029-consumers-are-idempotent-through-the-carried-identifier.md) | Consumers are idempotent through the carried identifier | Accepted |
| [0030](0030-deals-list-from-an-elasticsearch-projection.md) | The deals list is read from an Elasticsearch projection | Accepted; deviates from Q4 and Q5, adds Q7 |
| [0031](0031-module-private-messages-through-the-outbox.md) | Module-private messages through the outbox | Accepted; adds I8 |
| [0032](0032-production-image-configured-only-by-its-environment.md) | The production image is configured only by its environment | Accepted |
| [0033](0033-credentials-and-tls-for-the-backing-services.md) | Credentials and TLS for the backing services, in development too | Accepted; replaces in part 0014 and 0025; extended to Keycloak by 0034 |
| [0034](0034-stateless-authentication-with-an-oidc-resource-server.md) | Stateless authentication of the Api channel as an OIDC resource server, with Keycloak in the stack | Accepted; replaces in part 0019 |
| [0035](0035-phpstan-rules-for-contracts-and-readonly-classes.md) | PHPStan rules for the contracts and for readonly classes | Accepted |
| [0036](0036-doctrine-mapping-attributes-on-domain-classes.md) | Doctrine mapping attributes on domain classes | Accepted; supersedes 0004 |
| [0037](0037-classic-openapi-attributes-until-nelmio-reads-spec.md) | Classic OpenAPI attributes until Nelmio reads the spec attributes | Accepted |

## When to write one

- A decision that has a real alternative.
- Every deviation from a rule marked Default in the [architecture document](../03-architecture.md), with the reasoning.
- Every change to a rule marked Invariant, after the user approved it.

## Format

Each record has: Status, Context, Decision, Consequences, Alternatives considered. Records are short and numbered sequentially. The body of a record is never edited after acceptance; a changed decision is a new record that supersedes the old one, and the only line that changes in the old record is its Status, which then names the record that replaces it.

Where an older record and a newer one disagree, the newer one holds. The current rules are always the ones in the [architecture document](../03-architecture.md).
