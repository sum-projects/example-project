# 0015. Health reports every backing service and fails only on a required one

Status: Accepted (2026-11-15). Elasticsearch stays optional after the first read from it: the deals list falls back to PostgreSQL, by [0030](0030-deals-list-from-an-elasticsearch-projection.md). A fifth check, `identity_provider`, optional and last, is added by [0034](0034-stateless-authentication-with-an-oidc-resource-server.md).

## Context

`/health` checked the database and answered `503` when it failed. The platform now has three more backing services: Redis, Elasticsearch and RabbitMQ ([ADR 0012](0012-rabbitmq-behind-the-outbox.md), [ADR 0014](0014-redis-and-elasticsearch-ahead-of-need.md)). The user decided that Redis and Elasticsearch are checked by `/health`; whether RabbitMQ is, and which failure makes the answer a `503`, was open.

A `503` tells whatever watches the endpoint to stop sending requests. That is right when no request can be served and wrong when the API works without the service that failed.

## Decision

`/health` runs one check per backing service and reports each as `ok` or `fail`, in a fixed order: `database`, `redis`, `elasticsearch`, `rabbitmq`.

A check is **required** when no use case can be served without the service, and **optional** otherwise. Today:

| Check | Kind | Why |
| --- | --- | --- |
| `database` | Required | Every use case reads or writes it |
| `redis` | Optional | A cache that cannot be reached degrades to misses |
| `elasticsearch` | Optional | Nothing reads it yet |
| `rabbitmq` | Optional | The outbox absorbs a broker outage: requests succeed and events wait |

The overall `status` and the HTTP status follow from that:

| `status` | When | HTTP |
| --- | --- | --- |
| `ok` | Every check passed | 200 |
| `degraded` | Every required check passed, an optional one failed | 200 |
| `fail` | A required check failed | 503 |

Every check gives up quickly: the database after three seconds, as before, and each optional service after one second. A service that refuses the connection fails at once, so the limits matter only for one that does not answer at all; when nothing answers, the response takes about six seconds. One case escapes the limit: a broker that answers the greeting and then hangs, because the handshake timeout of `ext-amqp` is fixed at 12 seconds.

A check becomes required by a decision, recorded where the use case that depends on it is designed: Elasticsearch on the day a module serves a read from it.

## Consequences

- One request shows the state of the whole platform, and an operator sees a broker or cache outage without the API being taken out of rotation for it.
- RabbitMQ being optional is the outbox doing its job, visible in the health answer.
- `degraded` is a third value for clients of the endpoint to know. A probe that looks only at the HTTP status needs no change.
- Each call opens a connection to four services. The endpoint is for probes at intervals of seconds, not for every request.
- The relay's own health is not part of this endpoint: it is a separate process, watched through the depth of the outbox.

## Alternatives considered

- **Every check is required.** Rejected: an unused search cluster or a broker outage would mark a working API as down, and the second contradicts the reason the outbox exists.
- **Report only the database, as before.** Rejected by the user's decision for Redis and Elasticsearch, and a broker outage would stay invisible.
- **Separate liveness and readiness endpoints.** Not needed yet: one deployable, one probe. It becomes useful with an orchestrator that distinguishes them.
- **Leave RabbitMQ out because the API never talks to it.** Rejected: the API's process does not publish, but the platform's state is what the endpoint reports, and the check costs one connection.
- **Three seconds for every check.** Rejected: four silent services would hold the answer for twelve seconds.
