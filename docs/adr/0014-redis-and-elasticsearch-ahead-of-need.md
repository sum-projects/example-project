# 0014. Redis and Elasticsearch in the stack ahead of need

Status: Accepted (2026-11-15). Elasticsearch got its first index, the deals list of `Sales`, with [0030](0030-deals-list-from-an-elasticsearch-projection.md). The development security settings of both services are replaced by [0033](0033-credentials-and-tls-for-the-backing-services.md). Redis got its first user, the cache of the identity provider's keys, with [0034](0034-stateless-authentication-with-an-oidc-resource-server.md).

## Context

The project's working mode says that nothing is added for later: no code, package, tool or empty directory before it has a user. Q5 says that reads use the write database, and that a separate read model is introduced only for a concrete need.

On 2026-11-14 the user decided to add Redis and Elasticsearch to the platform now, before any module needs a cache or a search index. The project is a showcase, and the platform it shows is meant to be complete before the first module is built on it. This record states the exception and its limits.

## Decision

Both services join the default development stack, and the application is connected to them and no further:

- **Redis** backs the `cache.app` pool, through `ext-redis`. It is a cache and nothing else: no persistence, a memory limit with eviction of the least recently used keys, and no data that cannot be lost. `cache.system` stays local to the container. Sessions and Messenger do not use Redis.
- **Elasticsearch** runs as a single node with development settings: security and TLS off, reachable only inside the Compose network and on the host's loopback interface. The official client, `elasticsearch/elasticsearch`, is a service built in `Shared\Infrastructure` from `ELASTICSEARCH_URL`.
- **No index exists**, and no read model, projection or indexing code. Q5 is unchanged: the first index is created by the module whose read model needs it, as that module's decision, with an ADR if it departs from Q5.
- Both are reported by `/health` ([ADR 0015](0015-health-reports-every-backing-service.md)).

The rule against building for later stays in force for everything else. This exception covers these two services as described here.

## Consequences

- A module that needs a cache or a search index finds the service, the client, the configuration and the health check in place and adds only what is its own.
- Until then the stack carries a service nobody reads. Elasticsearch is the heavy one: about a gigabyte of memory and a slower start, locally and in CI.
- The Elasticsearch client and its HTTP client are dependencies that only a health check uses. They are kept current like any other.
- Security for both services is a development default. A production deployment supplies an authenticated, encrypted `ELASTICSEARCH_URL` and `REDIS_URL`; that belongs to the hardening milestone.
- The `cache.app` pool now leaves the process. A cache that cannot be reached degrades to misses; it does not fail a request.

## Alternatives considered

- **Add each service with its first user.** The project's own default, and the cheaper path. Set aside by the user's decision for these two services.
- **Add them under a Compose profile, off by default.** Not chosen: the user's decision puts them in the stack and under the health check, so they start with `make up` and in CI, and the client and the check are exercised on every run. With a profile the default answer of `/health` would be `degraded`.
- **Create a first index or a sample read model to prove the wiring.** Rejected: it would be a read model without a need, which is what Q5 forbids. The health check and one test of the client prove the wiring.
- **Redis for sessions or as a Messenger transport as well.** Rejected: nothing needs shared sessions, and messaging has its outbox and its broker.
