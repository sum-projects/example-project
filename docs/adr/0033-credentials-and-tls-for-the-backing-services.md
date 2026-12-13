# 0033. Credentials and TLS for the backing services, in development too

Status: Accepted (2026-12-12). Replaces the development security settings of Redis and Elasticsearch in [0014](0014-redis-and-elasticsearch-ahead-of-need.md), and the disabled TLS verification of `make api-fuzz` in [0025](0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md). Extended to Keycloak, a fifth service, by [0034](0034-stateless-authentication-with-an-oidc-resource-server.md).

## Context

Milestone M6, part 2: credentials and encryption for the backing services. Until now PostgreSQL, RabbitMQ, Redis and Elasticsearch spoke plain text inside the Compose network. PostgreSQL and RabbitMQ shared the committed password `!ChangeMe!`, Redis and Elasticsearch had no authentication at all, the application connected to PostgreSQL as a superuser and to RabbitMQ as an `administrator`, and the broker's password hash was committed in `docker/rabbitmq/definitions.json`.

The user decided on 2026-12-12:

- TLS and real credentials for all four services, **in the development stack too**, not in a production overlay. Development and production behave the same way.
- A make target creates a local certificate authority and the server certificates. Every service requires TLS and a password.
- The application **verifies** every certificate: no `verify=false`, no `sslmode=require` without verification.

On the same day the user chose, among the variants this record proposed: passwords generated per clone, RabbitMQ's management interface over HTTPS only, hardening of the observability profile limited to the collector's connections to the backing services, and verification of Caddy's certificate by `make api-fuzz`.

Open were where the authority and its keys live, how a fresh clone and CI get them, how passwords are produced and handed to Compose and to the application, the users and their privileges, the settings of each client, and what happens to the health checks, the tests, the collector, `api-fuzz` and `prod-check`.

Facts about the installed versions that shape the design (read in `vendor/`):

- Symfony's AMQP transport accepts `amqps://` with `cacert` (and `cert`, `key`, `verify`) in the DSN's query; without a CA it refuses `amqps://`; the default port of `amqps://` is 5671; `verify` is left to `ext-amqp`, where it is on by default.
- Symfony's Redis connection (`RedisTrait`) accepts `rediss://`, credentials as `user:password@` (an ACL user), and the PHP stream context of the TLS socket as `ssl[...]` in the query, which becomes the `stream` option of `ext-redis`. PHP streams verify the peer and its name by default; the name is the URL's host.
- Doctrine DBAL's `DsnParser` merges the query of `DATABASE_URL` into the connection parameters, and the `pdo_pgsql` driver passes `sslmode` and `sslrootcert` to libpq.
- The Elasticsearch client's own TLS options (`setCABundle()`) work only through an HTTP adapter it knows. The project hands it a PSR-18 client wrapped by the tracing decorator, which no adapter knows, so the authority has to be given to Symfony's HTTP client (`cafile`). Credentials in the URL's user information reach the request; Symfony's HTTP client turns them into a `Basic` header, and the tracing decorator already removes user information from `url.full`.

## Decision

### Who holds what

| Material | Where | Made by | Lifetime |
| --- | --- | --- | --- |
| Passwords | `docker/local/credentials.env`, gitignored and dockerignored, mode 0600 | The Makefile, from `/dev/urandom`, the first time any `make` target runs | Created once, never overwritten |
| The authority's key | Named volume `credentials_ca`, mounted only into the `credentials` service | `make credentials` | Created once; 10 years |
| The authority's certificate for the application, and for each of the four services its own directory with the authority's certificate, its certificate and key, and its rendered credential files (the broker's definitions, the Redis ACL, the three PostgreSQL passwords) | Named volume `credentials`; every consumer mounts only its own directory, read-only, through Compose's `subpath` | `make credentials` | Certificates renewed when they expire within 30 days or lack a required name; the rest rendered on every run |
| A copy of the authority's certificate for tools on the host | `docker/local/ca.crt`, owned by the developer | `make credentials` | Rewritten on every run |

**Passwords.** One password per account, 32 hexadecimal characters (128 bits) each, so that no value ever needs escaping in a URL, YAML, a shell or the Makefile:

| Variable | Account |
| --- | --- |
| `DATABASE_ADMIN_PASSWORD` | PostgreSQL superuser `postgres`; used by the image's initialisation only |
| `DATABASE_PASSWORD` | PostgreSQL role `app` |
| `DATABASE_MONITOR_PASSWORD` | PostgreSQL role `monitor` (the collector's exporter) |
| `RABBITMQ_PASSWORD` | RabbitMQ user `app` |
| `REDIS_PASSWORD` | Redis ACL user `app` |
| `ELASTICSEARCH_PASSWORD` | Elasticsearch file-realm user `app` |

The Makefile includes the file and exports these variables, so every `docker compose` it runs interpolates them, as it already does with `HOST_UID`. `compose.yaml` refers to them as `${NAME:?...}`: a `docker compose` command run outside `make` fails with a message that names `make`, instead of starting a service without a password. Compose's own `.env` is not used for them, because it is Symfony's committed `.env`.

**The `credentials` service.** A one-shot service under the Compose profile `tools`, built from the `base` stage of the Dockerfile (which has `openssl` and PHP), running as root because it sets owners. `make credentials` runs it; `make up` and `make up-observability` run `make credentials` first. It is idempotent and does, in order:

1. Creates the authority when `credentials_ca` holds none: an ECDSA P-256 key and a self-signed certificate (`CA:TRUE`, `pathlen:0`, `keyCertSign, cRLSign`), valid for 10 years.
2. For each of `database`, `rabbitmq`, `redis` and `elasticsearch`, issues a server certificate with an ECDSA P-256 key, valid for 397 days, with the subject alternative names `DNS:<service>`, `DNS:localhost` and `IP:127.0.0.1` (the last two for tools on the host through the published ports), extended key usage `serverAuth` (and `clientAuth` for `elasticsearch`, whose transport layer is also a client). It reissues one that expires within 30 days, lacks one of the names, or was not signed by the current authority. It fails with a message when the authority itself expires within 30 days.
3. Renders the broker's definitions (`rabbitmq/definitions.json`, with the salted SHA-256 hash of `RABBITMQ_PASSWORD`; the salt derives from the password, so the file changes only when the password does), the Redis ACL (`redis/users.acl`, with the SHA-256 of `REDIS_PASSWORD`) and the three PostgreSQL passwords as files that the image and its init script read, so that neither server nor the database container is given a plain-text password in its environment.
4. Sets owners and modes in `credentials`: certificates `0644`; each private key and each rendered credential file owned by `root` and by the group of the user its service runs as, mode `0640`. PostgreSQL accepts a key owned by root only with at most `0640`; the other services only need to read theirs. File modes are not what keeps a key from the application: the application never has the directory of a service mounted.
5. Copies the authority's certificate to `docker/local/ca.crt`, owned by `HOST_UID:HOST_GID`, and writes `docker/local/revisions.env`: a hash of each consumer's directory. `make up` passes each hash to Compose as a label of its service, so a service whose certificate or credential file changed is recreated and no other is.

The volume holds one directory per consumer: `public` (the authority's certificate, mounted by `php`, `relay`, `worker` and Alloy) and `database`, `rabbitmq`, `redis` and `elasticsearch`, each mounted only by its own service. A mount is the directory at `/run/credentials` (Elasticsearch inside its configuration directory, `config/credentials`, because it reads TLS files only from there), so the authority is `/run/credentials/tls/ca.crt` everywhere. An earlier layout, one directory that every service mounted, left the Redis key and ACL readable to any application container whose group number matched the image's; no permission scheme based on numeric groups is relied on any more. The authority's key is in a volume of its own so that no service ever has it mounted.

### TLS on every port of the four services

TLS 1.3 only, on every listener the four services open; no plain-text listener remains. No service asks the application for a client certificate: clients authenticate with a password over the verified channel.

| Service | Listener | Settings |
| --- | --- | --- |
| PostgreSQL | 5432 | `ssl=on`, the certificate and key from `/run/credentials/tls/`, `ssl_min_protocol_version=TLSv1.3`, and a committed `pg_hba.conf` that allows `hostssl` with `scram-sha-256` and rejects every other network connection; the socket inside the container uses `scram-sha-256` as well |
| RabbitMQ | AMQP 5671; management 15671; Prometheus 15691 | `listeners.tcp = none`; `ssl_options` and the `management.ssl.*` and `prometheus.ssl.*` listeners with the same certificate, `versions.1 = tlsv1.3`, `verify = verify_none`, `fail_if_no_peer_cert = false`. The image's own defaults that open 5672, 15672 or 15692 are replaced. The Erlang distribution port, used by the node and its command-line tools, is neither published nor encrypted; it is protected by the Erlang cookie |
| Redis | 6379 | `port 0`, `tls-port 6379`, the certificate, key and authority, `tls-auth-clients no`, `tls-protocols TLSv1.3` |
| Elasticsearch | HTTP 9200, transport 9300 | `xpack.security.enabled`, `xpack.security.http.ssl.*` and `xpack.security.transport.ssl.*` (verification mode `certificate`) with the files under `config/credentials/tls/`, `supported_protocols: TLSv1.3` |

The published ports keep their names (`POSTGRES_PORT`, `RABBITMQ_PORT`, `RABBITMQ_MANAGEMENT_PORT`, `REDIS_PORT`, `ELASTICSEARCH_PORT`). `RABBITMQ_PORT` now defaults to 5671 and `RABBITMQ_MANAGEMENT_PORT` to 15671.

### Users and least privilege

| Service | Account the application uses | Privileges | Other accounts |
| --- | --- | --- | --- |
| PostgreSQL | `app`, `LOGIN`, not a superuser, no `CREATEDB` or `CREATEROLE` | Owns the databases `app` and `app_test`, so it creates the schemas of its migrations and uses `public` there; `CONNECT` on both is revoked from `PUBLIC` | `postgres`, the image's superuser, used by nobody after initialisation; `monitor`, member of `pg_monitor`, `CONNECT` on `app`, for the collector's exporter |
| RabbitMQ | `app`, tag `management` (no longer `administrator`) | `configure`, `write` and `read` on `.*` in the virtual hosts `app` and `app_test`, which belong to the application alone. The tag lets the tests read the management API for `app_test` and a developer log into the interface; it grants no administration of users, policies or other virtual hosts | None. The default `guest` is not created, because the definitions are loaded at boot |
| Redis | ACL user `app` | `on`, keys `~*`, no channels (`resetchannels`), `+@all -@dangerous +info`: everything a cache needs, including `SCAN` and `UNLINK`, and `INFO`, which Symfony's cache reads before it clears a namespace; not `KEYS`, `FLUSHALL`, `CONFIG`, `DEBUG`, `MONITOR` or `SHUTDOWN` | `default` is `off` |
| Elasticsearch | File-realm user `app`, role `crm_app` | Cluster `monitor` (the health check and the worker's wait read the cluster); `manage`, `read` and `write` on the indexes and aliases `crm_*`, which covers `crm_dev_*`, `crm_test_*` and the indexes a rebuild creates | `elastic` has no password and cannot log in |

The role `crm_app` is committed in `docker/elasticsearch/roles.yml`. The user is added by the Elasticsearch container itself when it starts, with `elasticsearch-users useradd` and `ELASTICSEARCH_PASSWORD`, before it hands over to the image's entrypoint; the file realm lives in the container's configuration directory, so a recreated container adds it again.

PostgreSQL's roles and databases are created by the init script `docker/postgres/init/01-create-roles-and-databases.sh` on the first start of an empty `database_data`, with the passwords from its environment. PostgreSQL keeps them from then on: changing a database password means recreating `database_data`. RabbitMQ and Redis read their rendered files on every start, Elasticsearch adds its user on every start.

### What the application is given

Every client finds its authority in its own setting, in the form its library expects. The URLs carry the passwords; nothing else does.

| Variable | Development value (from `compose.yaml`) |
| --- | --- |
| `DATABASE_URL` | `postgresql://app:${DATABASE_PASSWORD}@database:5432/app?serverVersion=17&charset=utf8&sslmode=verify-full&sslrootcert=/run/credentials/tls/ca.crt` |
| `RABBITMQ_URL` | `amqps://app:${RABBITMQ_PASSWORD}@rabbitmq:5671/app?cacert=/run/credentials/tls/ca.crt` |
| `REDIS_URL` | `rediss://app:${REDIS_PASSWORD}@redis:6379?ssl[cafile]=/run/credentials/tls/ca.crt` |
| `ELASTICSEARCH_URL` | `https://app:${ELASTICSEARCH_PASSWORD}@elasticsearch:9200` |
| `ELASTICSEARCH_CA_FILE` | `/run/credentials/tls/ca.crt`; new, required and non-empty. A deployment against a service with a public certificate points it at the system's bundle |

No setting switches verification off: PostgreSQL is asked for `verify-full`, and the other three verify the peer and its name by default, which the settings leave alone. `.env` keeps the shape of each setting with the placeholder password `password-from-make-credentials`, because the `build` stage warms the cache from it ([ADR 0032](0032-production-image-configured-only-by-its-environment.md)); every container of the stack gets the real values from `compose.yaml`.

Code changes this implies, all in `Shared\Infrastructure` and inside the fence of [ADR 0018](0018-only-infrastructure-names-backing-service-clients.md):

- `ElasticsearchClientFactory::create(string $url, string $caFile, float $timeoutSeconds): Client` gives the authority to Symfony's HTTP client as `cafile` and refuses an empty one. The two client services take `%env(ELASTICSEARCH_CA_FILE)%`.
- `BrokerUrl` in `Shared\Infrastructure\Messaging` reads an AMQP URL the way the transport does (scheme, default port 5671 or 5672, user, password, virtual host, `cacert`, `verify`) and gives the credentials array of an `AMQPConnection`. The RabbitMQ health check uses it, and sends its one-second greeting probe over a TLS socket verified against the same authority and host name when the URL is `amqps://`, so a broker that accepts TCP and never completes the handshake fails the check within the same bound.
- The Redis connection and the database connection need no code change: their URLs carry everything.
- Every parameter that receives a URL with a password is marked `#[\SensitiveParameter]`.

### Health checks

`/health` keeps its checks, kinds and bounds ([ADR 0015](0015-health-reports-every-backing-service.md)). A check now also fails when the service's certificate cannot be verified or does not name the host.

Compose's own health checks go through TLS and authenticate where the tool needs it: PostgreSQL with `pg_isready` over a `verify-full` connection to `database` (it verifies the certificate and needs no password), Redis with `redis-cli --tls` as `app`, Elasticsearch with `curl --cacert` as `app` against `https://localhost:9200`. RabbitMQ keeps `rabbitmq-diagnostics ping`, which uses the Erlang distribution. The worker's wait for Elasticsearch uses `curl --cacert "$ELASTICSEARCH_CA_FILE"`.

### The collector

The observability profile must keep working against the hardened services: Alloy mounts the `public` directory of `credentials`, its PostgreSQL exporter connects as `monitor` with `sslmode=verify-full`, and it scrapes RabbitMQ's metrics from `https://rabbitmq:15691`, verifying the certificate. The traffic among Alloy, Tempo, Prometheus, Loki and Grafana, and Grafana's anonymous access, stay as [ADR 0016](0016-observability-with-opentelemetry.md) describes: they belong to a development-only profile and are not backing services of the application.

### Tests

The `test` environment uses the same accounts and the same TLS as `dev`: `app` owns `app_test`, is permitted on the virtual host `app_test`, and the role `crm_app` covers `crm_test_*`. Test support that opens its own connections (`tests/Support/Broker.php`, the cache pool test, the topology test, the health check tests) takes the URLs' TLS settings with them; the broker's management API is read over HTTPS on 15671. New integration tests prove the hardening rather than assume it:

- each of the four services refuses a plain-text connection;
- each refuses a client that trusts another authority (one generated by the test, in a temporary file);
- each refuses a client that reaches it under a name its certificate does not carry (the container's IP address);
- the settings of the test environment ask for verification: `verify-full`, `amqps` with a `cacert` and without `verify=false`, `rediss` with `ssl[cafile]` and without switching the peer checks off, `https`, and a readable `ELASTICSEARCH_CA_FILE`.

### `prod-check` and `api-fuzz`

`make prod-check` passes `ELASTICSEARCH_CA_FILE` with the other settings it copies from the `php` container, and mounts the `public` directory of the same `credentials` volume read-only at `/run/credentials`, found through the mounts of the `php` container as the network already is. The settings reach the container through a temporary file of mode 0600, because the URLs carry passwords that a command line would show. The production image itself stays as [ADR 0032](0032-production-image-configured-only-by-its-environment.md) built it: a deployment mounts its own authority and names it in the settings.

`make api-fuzz` talks to Caddy, not to a backing service, but no verification is left switched off anywhere: Schemathesis now verifies Caddy's certificate for `localhost` against Caddy's own local root, which Caddy keeps in the volume `caddy_data` at `caddy/pki/authorities/local/root.crt`. The Schemathesis container mounts that volume read-only at `/data`, found through the mounts of the `php` container, and is given the root's path instead of `--tls-verify false`. Caddy keeps its authority in a directory only its own user may read, so the container runs as the uid of the `php` container.

### Existing clones

A clone that ran the stack before this change has a `database_data` volume initialised with the superuser `app` and the old password, which the init script will not touch again. It is removed once (`make down`, then `docker volume rm <project>_database_data`) and rebuilt with `make up` and `make migrate`. The broker re-imports its definitions and Elasticsearch adds its user on the next start, so `rabbitmq_data` and `elasticsearch_data` are kept.

## Consequences

- The development stack exercises exactly the code paths a deployment uses: TLS handshakes, certificate verification and authentication happen on every connection, in every test and in CI.
- A fresh clone and CI need nothing new: `make up` creates the passwords, the authority and the certificates. The first `make up` takes a few seconds longer.
- `docker compose` must be run through `make`, which was already the rule; a bare command fails with a message that says so. CI's step that prints the stack's logs on failure goes through `make logs FOLLOW=no`.
- The passwords exist on the developer's disk, in a gitignored file readable by the developer only, and in the environment of the containers that use them (the database container reads its own from files). Processes that write their environment to disk keep them too: the gitignored caches under `var/` (the compiled container, PHPStan's) can contain the URLs of the environment they were built in, and are gitignored and dockerignored but written under the developer's umask, so another local user may read them where the home directory lets them through. The authority's key exists only in its volume. Nothing secret is committed any more: `docker/rabbitmq/definitions.json` with its hash is deleted.
- Rotating a password other than PostgreSQL's means editing the file and running `make up`, which recreates the services and application containers that hold it; PostgreSQL's means recreating `database_data`. Renewing a certificate is automatic at `make up`, which recreates the service that uses it. Losing the file makes the next `make` create new passwords, which PostgreSQL refuses until `database_data` is recreated; the Makefile warns when a database volume exists.
- Each private key is readable by its service's group, whose numeric identifier is that of the pinned image, and only its service mounts it. Changing an image can change the group; the service then fails to start, loudly.
- The connections cost a TLS handshake. The application opens few: one database connection per process, one broker connection per worker, a cache connection per request, and Elasticsearch requests that the HTTP client keeps alive.
- `/health` and the tests now also report a certificate that cannot be verified.
- The Erlang distribution port of RabbitMQ stays plain, inside the Compose network and protected by the cookie.
- `make api-fuzz` needs the root that Caddy creates in `caddy_data` when it first serves `localhost` over HTTPS; the stack being up is already a precondition of the target.

## Alternatives considered

- **TLS and passwords in a production overlay only.** Rejected by the user: development would never exercise the code paths that production depends on.
- **Fixed development passwords committed in `compose.yaml`.** Simpler: no generation, the same values on every machine. Rejected by the user: a committed password is a well-known one, secret scanners flag it, and the stack would never show that credentials come from outside the repository, which is how every deployment works.
- **Fixed committed defaults that a gitignored file may override.** Flexible, but two sources for every password, and the committed one is what most clones would run on. Rejected by the user.
- **RabbitMQ's management interface over plain HTTP on 15672, on the host's loopback.** Convenient in a browser without importing the authority. Rejected by the user: it would be the one plain-text listener left, and the tests read the same API.
- **TLS inside the observability profile and a login for Grafana.** Fuller, but Alloy, Tempo, Loki, Prometheus and Grafana are a development-only profile ([ADR 0016](0016-observability-with-opentelemetry.md)), not backing services of the application. Rejected by the user; only the collector's connections to the backing services are hardened, because the services now refuse anything else.
- **`make api-fuzz` with TLS verification off, as before.** It talks to Caddy, not to a backing service, so it was outside the letter of the decision. Rejected by the user: verifying costs one mount and one flag, and leaves no `verify=false` in the repository.
- **Certificates and keys in a gitignored host directory, bind-mounted.** Simpler to inspect. Rejected: PostgreSQL accepts a key only when it is owned by its user or by root, and the other services run under other identifiers, so the keys would be owned by foreign users on the developer's disk and could not be removed without `sudo`, or each service would need a wrapper that copies its key.
- **The certificates made by `elasticsearch-certutil`, or by a separate `openssl` image.** The first ties the tool to one service's image and cannot render the broker's hash; the second is a new image dependency. The `base` stage already has `openssl` and PHP.
- **Docker secrets for the application.** The clients take their credentials in URLs; a secret file would need a second form of every setting, different from the one a deployment uses. The services that would benefit get hashed files instead.
- **Passwords in Symfony's `.env.local`, composed into the URLs by Dotenv.** Idiomatic for Symfony, but the containers' environment would no longer hold the settings, which `prod-check` copies and the worker's shell script reads, and the backing services would still need the passwords through Compose.
- **An API key for Elasticsearch instead of a user.** Equivalent in privilege; but a key is minted through the API by an administrator after the cluster is up, which needs a bootstrap step with `elastic` and a password for it. A file-realm user is declared before the cluster starts.
- **A native-realm user created by a setup container, as Elastic's own Compose example does.** More moving parts: a service that waits for the cluster and a superuser password, for the same result.
- **One `TLS_CA_FILE` for every client.** Uniform, but each library already has its own place for the authority in its URL, a deployment may use different authorities for different services, and a module's transport would have to repeat the option. Only Elasticsearch, whose URL has no such place, gets a variable.
- **A guard in the application that refuses settings without verification.** It would parse four URL dialects that the libraries already parse. The servers refuse plain text, the libraries verify by default, and a test asserts that the settings of the test environment ask for verification.
- **Client certificates (mutual TLS).** Stronger authentication than a password, but every client and tool would need a certificate and a key, and a deployment would need a way to issue them. Passwords over verified TLS meet the user's decision.
- **TLS 1.2 as well.** Every client and server in the stack speaks TLS 1.3, so there is nothing older to support.
- **RSA keys.** Universally accepted, but larger and slower than ECDSA P-256, which every component here supports.
