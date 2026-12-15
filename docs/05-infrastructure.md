# Infrastructure

## Stack

| Concern | Choice |
| --- | --- |
| Language | PHP 8.5, `declare(strict_types=1)` everywhere |
| Framework | Symfony 8.1 |
| Application server | FrankenPHP (Caddy plus PHP in one container) |
| Database | PostgreSQL 17 |
| ORM and SQL | Doctrine ORM (write side), Doctrine DBAL (read side), Doctrine Migrations |
| Request mapping | Symfony Serializer, PropertyAccess and PropertyInfo, behind `#[MapRequestPayload]` and `#[MapQueryString]` |
| Messaging | Symfony Messenger: a transactional outbox on PostgreSQL (Doctrine transport) with RabbitMQ behind it (AMQP transport, `ext-amqp`) |
| Cache | Redis for the `cache.app` pool and the pool of the identity provider's keys, through `ext-redis` |
| Authentication | Symfony SecurityBundle: a stateless firewall with the `access_token` authenticator and its `oidc` token handler, verifying ES256 JWTs with web-token/jwt-library ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)) |
| Identity provider | Keycloak 26.8.2, in an image built from `quay.io/keycloak/keycloak:26.8.2` with `curl` added from a `registry.access.redhat.com/ubi9:9.8` build stage, with the realm `crm` imported from `docker/keycloak/realm/crm.json` |
| Search | Elasticsearch with the official PHP client; one index, the deals list of `Sales` ([ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md)) |
| Logging | Monolog, JSON on stderr |
| Telemetry | OpenTelemetry API and SDK, exported over OTLP; Grafana Alloy, Tempo, Prometheus, Loki and Grafana under a Compose profile |
| API description | OpenAPI 3.0.3 generated from attributes by nelmio/api-doc-bundle; Swagger UI in development through `symfony/twig-bundle` and `symfony/asset` ([ADR 0025](adr/0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md)) |
| Coding standard | ECS with the PHP-CS-Fixer rules and Slevomat and project sniffs ([ADR 0024](adr/0024-ecs-runs-the-coding-standard.md)) |
| API tests | osteel/openapi-httpfoundation-testing validates every exchange against the description; Schemathesis fuzzes it (`make api-fuzz`) |

The project tracks the newest stable PHP and Symfony releases rather than an LTS line. Versions are pinned in `composer.json` and the Dockerfile, the images of the backing services in `compose.yaml`, and this table is updated when they change. ECS (through PHP-CS-Fixer's migration sets) and Rector read the required versions from `composer.json`, so raising a version there also raises the language level they enforce.

## Docker

`compose.yaml` defines the development stack. `make up` starts these services:

| Service | Purpose |
| --- | --- |
| `php` | FrankenPHP serving the API on `https://localhost` |
| `relay` | Same image, with a cache directory of its own (`/tmp/relay/cache`), because the quality gate rebuilds the one in the shared source tree. Waits for the installed dependencies and the migrations, declares the broker topology, then runs `messenger:consume outbox`: moves integration events from the outbox to RabbitMQ. It ends on SIGTERM after the message in hand, through `pcntl`, and after an hour or at 128 MB |
| `worker` | Same image, with a cache directory of its own (`/tmp/worker/cache`). Waits like the relay, runs `shared:messaging:setup`, waits for Elasticsearch (`curl` with `--cacert "$ELASTICSEARCH_CA_FILE"`, up to 15 tries, each at most 2 seconds followed by a 2-second pause, at most a minute), runs `shared:search:setup`, whose failure it reports and survives because Elasticsearch is optional, then `messenger:consume --all`, excluding the transports `outbox`, `events` and `failed`: runs the handlers of every module's queue. It ends on SIGTERM after the message in hand, and after an hour or at 128 MB |
| `database` | PostgreSQL over TLS only, with the roles `app`, `monitor` and `keycloak` beside its superuser; a named volume and a health check |
| `rabbitmq` | RabbitMQ over TLS only, with the management and Prometheus plugins, the user `app` and the virtual hosts `app` and `app_test` loaded from rendered definitions at boot; a named volume and a health check |
| `redis` | Redis as a cache, over TLS only, with the ACL user `app` and the default user off: no persistence, a memory limit, least-recently-used eviction; a health check |
| `elasticsearch` | A single Elasticsearch node with security on: TLS on HTTP and transport, the file-realm user `app` with the role `crm_app`; the disk threshold off and a capped heap; a named volume `elasticsearch_data`, so `make down` and `make up` keep the index; a health check |
| `keycloak` | The identity provider, Keycloak 26.8.2, built from `docker/keycloak/Dockerfile` (a `ubi9:9.8` build stage adds `curl`) for PostgreSQL: HTTPS only on 8443, its state in the database `keycloak`, the realm `crm` imported on its first start; a readiness check on the management port. See [Keycloak](#keycloak) |

The volume `credentials` holds one directory per consumer, and each consumer mounts only its own, read-only, through Compose's `subpath`: `php`, `relay`, `worker` and `alloy` mount `public` at `/run/credentials`, which holds the authority's certificate and nothing else, so no private key is ever visible to the application or the collector; `database`, `rabbitmq`, `redis` and `keycloak` mount their own directory at `/run/credentials`, and `elasticsearch` its own at `config/credentials`. See [Credentials and TLS](#credentials-and-tls).

One service belongs to the Compose profile `tools` and is never started by `make up`:

| Service | Purpose |
| --- | --- |
| `credentials` | A one-shot run of the `base` image as root, by `make credentials`: creates the certificate authority and the server certificates, renders the credential files of PostgreSQL, RabbitMQ and Redis, writes `docker/local/revisions.env`, and copies the authority's certificate to `docker/local/ca.crt` |

`make keycloak-import` also runs the `keycloak` service once, as a one-off container that imports the realm, while the service itself is stopped.

The services of the `observability` profile start only with `make up-observability`:

| Service | Purpose |
| --- | --- |
| `alloy` | The collector: receives OTLP from the application, scrapes metrics, tails the containers' logs |
| `tempo` | Stores traces |
| `prometheus` | Stores metrics |
| `loki` | Stores logs |
| `grafana` | Dashboards and exploration, provisioned from `docker/observability/grafana/` |

The Dockerfile is multi-stage:

- `base`: PHP extensions, among them `amqp`, `redis` and `pcntl` (with which a worker finishes its message before it stops); `APP_SHARE_DIR=var/share`
- `dev`: Composer, Xdebug and development configuration, source mounted as a volume
- `build`: Composer, dependencies installed without dev packages, an authoritative class map and the warmed cache; then a `.env.local.php` that holds only `APP_ENV=prod`, and no `.env` ([ADR 0032](adr/0032-production-image-configured-only-by-its-environment.md))
- `prod`: the application copied from `build` onto `base`, the production `php.ini`, opcache preloading, no source mount, the non-root user `app`, who owns only `var/`; no compiler or extension installer, no Composer, no Xdebug and no development default, so every setting comes from the container's environment

`compose.override.yaml` holds development-only settings. A separate `app_test` database is created by the database container's init script so tests never touch development data; in the `test` environment Doctrine selects it by appending `_test` to the database name. RabbitMQ has a virtual host `app_test` for the same reason.

Working with the stack:

- After a fresh clone run `make up`, then `make install` and `make migrate`. The first `make` command creates the passwords; `make up` creates the certificate authority and the certificates before it starts the stack. The worker sets up the search index when it starts, and fills it from the deals that exist.
- Always run Docker Compose through `make`. It passes the host user's uid and gid to the build, so the `dev` container runs as that user and the files it creates in the mounted source stay owned by the developer, and it exports the passwords that `compose.yaml` interpolates. A `docker compose` command run by hand fails with a message that says so.
- Host ports can be changed with `HTTP_PORT`, `HTTPS_PORT`, `HTTP3_PORT`, `POSTGRES_PORT` (5432), `RABBITMQ_PORT` (5671), `RABBITMQ_MANAGEMENT_PORT` (15671), `REDIS_PORT` (6379), `ELASTICSEARCH_PORT` (9200), `KEYCLOAK_PORT` (8443) and `GRAFANA_PORT`. Every backing service and Grafana are published on `127.0.0.1` only. A tool on the host reaches a backing service over TLS as `localhost`, trusting `docker/local/ca.crt`, with the password from `docker/local/credentials.env`. `KEYCLOAK_PORT` is also part of the issuer of every token, so changing it changes `OIDC_ISSUER` with it, which `compose.yaml` does.
- A clone that ran the stack before credentials and TLS were introduced, or before Keycloak was, removes its `database_data` volume once (`make down`, then `docker volume rm <project>_database_data`), because PostgreSQL keeps the roles, databases and passwords it was initialised with; then `make up` and `make migrate` ([ADR 0033](adr/0033-credentials-and-tls-for-the-backing-services.md), [ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)).
- The stack runs between `make up` and `make down`, which removes the containers. Only the `relay` and the `worker` have `restart: always`: while the stack is up one that exits is started again, and it is also started again when the Docker daemon restarts, without `make up`. No other service comes back by itself.
- The `relay` and the `worker` do not need a finished installation to start. Until the dependencies are installed and the migrations have run they wait; then they declare the broker topology and begin to consume.
- Caddy executes only the front controller `public/index.php`; every other file in `public/` is served as a static file and other PHP files are never executed or exposed.
- The five backing services run with TLS and passwords in development as in a deployment; only Grafana keeps a development default, anonymous access.

## Makefile contract

The Makefile is the only entry point for developers, agents and CI. Every target that runs PHP runs it inside the `php` container.

| Target | Action |
| --- | --- |
| `up`, `down`, `logs` | Manage the stack. `up` runs `credentials`, then starts the default services and recreates one whose certificate or credential file changed; `down` stops everything, the observability services included, and keeps the volumes; `logs` follows the logs, and prints them and ends with `FOLLOW=no` |
| `up-observability` | `credentials`, then the default services together with the `observability` profile, with telemetry export switched on |
| `credentials` | Run the `credentials` service: create the certificate authority if there is none, issue or renew the server certificates of `database`, `rabbitmq`, `redis`, `elasticsearch` and `keycloak` (renewed when they expire within 30 days, lack a name or were not signed by the current authority), render the credential files of PostgreSQL, RabbitMQ and Redis from the passwords, write `docker/local/revisions.env` and copy the authority's certificate to `docker/local/ca.crt`. It fails with a message when the authority itself expires within 30 days (remove the volumes `credentials` and `credentials_ca` and run `make up`). Safe to repeat: the files are the same on every run, so only a change shows in `up`. The passwords themselves, `docker/local/credentials.env`, are created by the first `make` command of a clone; a later `make` adds a value for every name the file lacks and never changes one it has |
| `compose-check` | Validate the Compose definition, the `observability` and `tools` profiles included, without starting anything |
| `sh` | Shell in the `php` container |
| `install` | `composer install` |
| `migrate` | Run migrations; succeeds when there is nothing to run |
| `migration` | Generate a migration for one module (`MODULE=Leads`) from its mapping changes, limited to the module's schema, and format it with ECS `--fix`; fails and leaves no file when the mapping has none. `MODULE=Shared` does the same for the schema `shared` |
| `messaging-setup` | Declare the exchanges and every queue and binding on RabbitMQ; safe to repeat |
| `search-setup` | Create every module's search index and its alias where the alias is missing, fill a created index from the module's tables, and report an index whose mapping is outdated (`shared:search:setup`); safe to repeat |
| `deals-reindex` | Rebuild the deals index of `Sales` from `sales.deal` behind its alias, without downtime, and print the number of deals written (`sales:deals:reindex`) |
| `token` | Print an access token of the client `crm-tools` with the scope `crm-api`, for manual calls: `curl -H "Authorization: Bearer $(make -s token)" ...`. `curl` in the `php` container requests it from `https://keycloak:8443`, verified against `OIDC_CA_FILE`; the client's secret reaches `curl` on standard input, never as an argument. Valid for five minutes |
| `keycloak-import` | Replace the realm `crm` from `docker/keycloak/realm/crm.json`: stop `keycloak`, run `kc.sh import --override true` in a one-off container of the service, start it again alone, under its credentials revision so that no other service is recreated, and wait for it, then clear the pool `cache.api.oidc_discovery` of the `dev` environment, because the imported realm has new keys. Needed after a change to the realm file or to `KEYCLOAK_TOOLS_CLIENT_SECRET`; tokens issued before it are refused |
| `cs`, `cs-fix` | ECS check, check with `--fix`; both run `vendor/bin/ecs check --no-blink`, on the PHP engine, so that the project's own sniff always runs |
| `stan` | PHPStan; compiles the dev container first, because the Symfony extension reads it |
| `deptrac` | Deptrac with the rules in `deptrac.php` |
| `rector`, `rector-fix` | Rector dry run, apply |
| `test` | All suites; accepts `FILTER=` and `FILE=`. Passes `KEYCLOAK_TOOLS_CLIENT_SECRET` to PHPUnit by name, for the one channel test that asks Keycloak for a real token |
| `test-unit`, `test-integration`, `test-functional` | One suite; the last two pass the secret as `test` does |
| `api-fuzz` | Schemathesis 4.35.3 (a Docker image) on the network of the `php` container, against `https://localhost/api/doc.json`, with every check but `positive_data_acceptance`, `ignored_auth` among them. It verifies Caddy's certificate against Caddy's local root: the volume `caddy_data`, found through the mounts of the `php` container, is mounted read-only at `/data`, and `--tls-verify` names `/data/caddy/pki/authorities/local/root.crt`. Caddy keeps its authority in a directory only its own user may read, so Schemathesis runs as the uid of the `php` container, with `/tmp` as its working directory, where it writes its coverage report ([ADR 0033](adr/0033-credentials-and-tls-for-the-backing-services.md)). It authenticates through the hook `docker/schemathesis/hooks.py`, which requests and renews a token of `crm-tools` from `https://keycloak:8443`, trusting the directory `public` of the volume `credentials`, mounted read-only beside `caddy_data`; the client's secret is passed to the container by name. Before it fuzzes, it requires `GET /api/v1/leads` with such a token to answer 200, so that a token the API refuses cannot turn every answer into a documented 401 ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)). It writes to the development database and is not part of `qa` |
| `prod-check` | Build the `prod` stage and check that it runs as a user other than root on the production `php.ini`, has `curl` for its health check, and holds no Composer, Xdebug, compiler, extension installer or `.env`, and a `.env.local.php` with `APP_ENV` alone; then start it on the network of the running stack, with the settings of the `php` container (`ELASTICSEARCH_CA_FILE` and the four `OIDC_*` settings among them) in a temporary file of mode 0600 that is removed afterwards, because the URLs carry passwords that a command line would show, the directory `public` of the volume `credentials`, found through the mounts of the `php` container, mounted read-only at `/run/credentials` as there, a random `APP_SECRET` and plain HTTP on port 80, and require `/health` to answer 200 with every check `ok` within 30 seconds. Then it requires `GET /api/v1/leads` to answer 401 with `application/problem+json` and a `WWW-Authenticate: Bearer` header without a token, and 200 with a token of `crm-tools`, which reaches `curl` through its configuration on standard input. On failure it prints the last answer and the container's log; the container is removed however the check ends. Needs the stack up and the development database migrated |
| `infection` | Mutation testing of `Domain` and `Application`: one Infection run for each module and for `Shared`, found from the directories of `src/`, each limited to its directory, given as a positional path, and held to `minMsi` of `infection.json5` on its own; a run without mutations fails. Every unit runs, the failing ones are named at the end, and each writes `var/infection/<Unit>.log` and a summary `<Unit>.json` ([quality standards](06-quality-standards.md#quality-gate)) |
| `audit` | `composer audit` |
| `qa` | `cs`, `rector`, `stan`, `deptrac`, `test` in that order |

`test`, `test-integration` and `test-functional` first bring the schema of `app_test` up to date with the migrations, so the tests run against the same schema as the application, locally and in CI.

## Configuration

- Configuration comes from environment variables. `.env` contains safe development defaults; real secrets are never committed. Its four backing-service URLs have the shape of the real ones with the placeholder password `password-from-make-credentials`: the containers of the stack get the real values from `compose.yaml`, and the `build` stage of the image only warms its cache from them. The four `OIDC_*` settings hold no secret and have their development values there too. The application holds no secret of the identity provider: it never requests a token.
- The production image has none of those defaults: it sets `APP_ENV=prod` and `APP_SHARE_DIR=var/share`, the latter fixed when the image is built because the kernel compiles its directories into the container, and every variable in the table below, and also `APP_SECRET`, `DEFAULT_URI` and the `SERVER_NAME` of Caddy, must be given to the container ([ADR 0032](adr/0032-production-image-configured-only-by-its-environment.md)). A missing one fails the process when it is first read.
- Every top-level directory of `src/` (a module, `Shared`, `Delivery`) wires itself in its own `config/`: `services.yaml`, `routes.yaml` and `packages/*.yaml` for its slice of bundle configuration. The application's `config/services.yaml` and `config/routes.yaml` import those files by pattern and register nothing themselves, so adding a module changes no shared file. See the [architecture document](03-architecture.md#module-configuration).
- The buses, the outbox, the relay and the broker topology that belongs to no module are configured in `src/Shared/config/packages/messenger.yaml`. `src/Shared/config/packages/uid.yaml` pins the UUID version to 7 ([ADR 0027](adr/0027-uuid-factory-port.md)); the OpenAPI description is configured in `src/Delivery/config/packages/nelmio_api_doc.yaml`, and the firewall of the `Api` channel in `src/Delivery/config/packages/security.yaml`, the only security configuration of the application. `src/Delivery/config/packages/framework.yaml` declares the pool of the provider's keys, `cache.api.oidc_discovery`, and the options of the framework's default HTTP client, which only the OIDC discovery uses: the provider's authority (`OIDC_CA_FILE`) and two seconds for a request. Logging, the cache and validation are application-wide and stay in `config/packages/`.
- Service wiring uses autowiring and autoconfiguration. Handlers join their bus through the marker interfaces `CommandHandler`, `QueryHandler` and `EventHandler`, declared once for the whole application when the container is built, which keeps the Application layer free of Messenger ([ADR 0009](adr/0009-vendor-free-application-and-contracts.md), [ADR 0010](adr/0010-bus-contracts-and-shared-failure-types.md)).
- Test-only services and bundle settings are in `config/services_test.yaml` and `config/packages/test/` ([ADR 0017](adr/0017-test-only-wiring-in-the-application-configuration.md)).

| Variable | Development default | Used for |
| --- | --- | --- |
| `DATABASE_URL` | `postgresql://app:<password>@database:5432/app?serverVersion=17&charset=utf8&sslmode=verify-full&sslrootcert=/run/credentials/tls/ca.crt` | PostgreSQL; tests use `app_test` |
| `RABBITMQ_URL` | `amqps://app:<password>@rabbitmq:5671/app?cacert=/run/credentials/tls/ca.crt` | The message broker; tests use the virtual host `app_test` |
| `REDIS_URL` | `rediss://app:<password>@redis:6379?ssl[cafile]=/run/credentials/tls/ca.crt` | The `cache.app` pool |
| `ELASTICSEARCH_URL` | `https://app:<password>@elasticsearch:9200` | The two Elasticsearch clients |
| `ELASTICSEARCH_CA_FILE` | `/run/credentials/tls/ca.crt` | The authority the Elasticsearch clients trust; required and not empty. A deployment against a certificate of a public authority names the system's bundle |
| `OIDC_ISSUER` | `https://localhost:${KEYCLOAK_PORT:-8443}/realms/crm` | The only `iss` the API accepts; the health check of the provider compares it with the discovery document |
| `OIDC_AUDIENCE` | `crm-api` | The value a token's `aud` must contain |
| `OIDC_DISCOVERY_URL` | `https://keycloak:8443/realms/crm/` | Where the API finds the provider's discovery document and, through it, its keys; ends with a slash |
| `OIDC_CA_FILE` | `/run/credentials/tls/ca.crt` | The authority the provider's certificate is verified against, by the discovery and by the health check |
| `OTEL_SDK_DISABLED` | `true` | Switches trace export off; `make up-observability` sets it to `false` |
| `OTEL_EXPORTER_OTLP_ENDPOINT` | `http://alloy:4318` | Where spans are sent when export is on |
| `OTEL_SERVICE_NAME` | `crm-api` in `php`, `crm-relay` in `relay`, `crm-worker` in `worker` | The name of the process in traces |

## Credentials and TLS

Decided in [ADR 0033](adr/0033-credentials-and-tls-for-the-backing-services.md), and extended to Keycloak by [ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md). The five backing services accept only TLS 1.3, and the four that hold the application's data only authenticated clients, in development as in a deployment; the application verifies each server's certificate and host name. Keycloak serves the public endpoints of an identity provider (discovery, keys, token) to anyone, and its administration only to its administrator. No setting switches verification off: PostgreSQL is asked for `verify-full`; the AMQP, Redis and HTTP clients verify by default, and the settings leave that alone. No client presents a certificate of its own.

### Where everything lives

| Material | Where | Made by |
| --- | --- | --- |
| Passwords, one per account, 32 hexadecimal characters | `docker/local/credentials.env`, gitignored and dockerignored, mode 0600 | The Makefile, from `/dev/urandom`, the first time any `make` target runs; never overwritten |
| The authority's key | Volume `credentials_ca`, mounted only into the `credentials` service | `make credentials`, once |
| For the application and the collector: `public/tls/ca.crt`. For each of `database`, `rabbitmq`, `redis`, `elasticsearch` and `keycloak`, its own directory: `<service>/tls/ca.crt`, `<service>/tls/<service>.crt`, `<service>/tls/<service>.key`, and `database/admin_password`, `database/app_password`, `database/monitor_password`, `database/keycloak_password`, `rabbitmq/definitions.json`, `redis/users.acl` | Volume `credentials`; each consumer mounts one directory, read-only, at `/run/credentials` (Elasticsearch at `config/credentials`) | `make credentials` |
| A copy of the authority's certificate for tools on the host | `docker/local/ca.crt` | `make credentials` |
| The revision of what each consumer reads, a hash that Compose carries as the label `credentials.revision` | `docker/local/revisions.env`, gitignored, mode 0600 | `make credentials` |

The Makefile includes `docker/local/credentials.env` and exports its variables to every `docker compose` it runs; `compose.yaml` interpolates them where a service or a URL needs one, and fails when one is missing. The database container is given no password in its environment: the image reads the superuser's from `POSTGRES_PASSWORD_FILE`, and the init script the two roles' from files in its directory. Where a password has to be passed to a tool, it goes through standard input (Elasticsearch's user tool, curl's configuration, `psql`), never an argument that the process list would show. The URLs of the application carry passwords, so every file that a process writes from its environment holds them too: that includes the caches under `var/` (the compiled container, PHPStan's), which are gitignored and never part of an image, but are written under the developer's umask, so another local user may read them where the home directory lets them through.

If `docker/local/credentials.env` is lost, the next `make` creates new passwords and warns when a database volume exists: PostgreSQL keeps the passwords it was initialised with and refuses the new ones, so restore the file or remove `database_data` and start again.

| Variable | Account |
| --- | --- |
| `DATABASE_ADMIN_PASSWORD` | PostgreSQL superuser `postgres`, used only when the database is initialised |
| `DATABASE_PASSWORD` | PostgreSQL role `app` |
| `DATABASE_MONITOR_PASSWORD` | PostgreSQL role `monitor`, the collector's exporter |
| `RABBITMQ_PASSWORD` | RabbitMQ user `app` |
| `REDIS_PASSWORD` | Redis ACL user `app` |
| `ELASTICSEARCH_PASSWORD` | Elasticsearch file-realm user `app` |
| `KEYCLOAK_ADMIN_PASSWORD` | Keycloak's bootstrap administrator `admin` of the realm `master`, created on the first start of an empty database |
| `KEYCLOAK_DATABASE_PASSWORD` | PostgreSQL role `keycloak` |
| `KEYCLOAK_TOOLS_CLIENT_SECRET` | The secret of the confidential client `crm-tools` of the realm `crm`; given to Keycloak, to the tests that ask for a real token, to `make token`, `api-fuzz` and `prod-check`, never to the application |

The authority is ECDSA P-256, valid for 10 years. Each server certificate is ECDSA P-256, valid for 397 days, names `<service>`, `localhost` and `127.0.0.1`, and is renewed by `make credentials` (and so by `make up`) when it expires within 30 days. `make up` then recreates exactly the services whose directory changed: each carries the revision of its directory as a label, so a renewed certificate or a changed password recreates the service, and only that one (and the application containers when the authority changes). The broker's password hash uses a salt derived from the password, so that its definitions change only when the password does. Certificates are readable by everyone, but they sit in the directory of their service; each key and each rendered credential file is owned by root and by the group of its service's user, mode 0640, in a directory only that service mounts. The application's containers have the authority's certificate and nothing else.

### Per service

| Service | Listeners | Application's account and privileges |
| --- | --- | --- |
| PostgreSQL | 5432, `ssl=on`, `ssl_min_protocol_version=TLSv1.3`; `docker/postgres/pg_hba.conf` allows `hostssl` with `scram-sha-256` and rejects every other network connection | `app`: not a superuser, no `CREATEDB` or `CREATEROLE`; owns the databases `app` and `app_test`. `monitor` is a member of `pg_monitor` with `CONNECT` on `app`. `keycloak` is not a superuser, has no `CREATEDB` or `CREATEROLE`, and owns the database `keycloak`, on which `CONNECT` is revoked from `PUBLIC`. The init script creates the three roles and the three databases on the first start of an empty volume |
| RabbitMQ | AMQP 5671, management 15671 and Prometheus 15691, all TLS; no plain-text listener. The Erlang distribution port is internal and protected by the cookie | `app`, tag `management`; every permission on the virtual hosts `app` and `app_test` and none elsewhere. Loaded from the rendered definitions at every boot |
| Redis | 6379 with TLS, the plain port off, no client certificates | ACL user `app`: all keys, no channels, `+@all -@dangerous +info`. The user `default` is off. Read from the rendered ACL file at every start |
| Elasticsearch | HTTP 9200 and transport 9300, both TLS | File-realm user `app`, added by the container when it starts, with the role `crm_app` from `docker/elasticsearch/roles.yml`: cluster `monitor`; `manage`, `read` and `write` on `crm_*`. `elastic` cannot log in |
| Keycloak | HTTPS 8443 (`KC_HTTPS_PROTOCOLS=TLSv1.3`), plain HTTP off; the management interface on 9000, with the same TLS settings, inside the network only | The application has no account: it reads the public discovery document and keys. Keycloak itself connects to PostgreSQL as `keycloak`, which owns only the database `keycloak`, with `sslmode=verify-full`. The administrator `admin` exists in the realm `master` only |

Changing a password other than PostgreSQL's and Keycloak's means editing `docker/local/credentials.env` and running `make up`, which recreates the services that hold it and the application containers that connect with it. PostgreSQL keeps the passwords it was initialised with, so changing one of its passwords, `KEYCLOAK_DATABASE_PASSWORD` included, means removing `database_data` as well. Keycloak keeps its administrator in its database, so `KEYCLOAK_ADMIN_PASSWORD` counts only on the first start; `KEYCLOAK_TOOLS_CLIENT_SECRET` takes effect with `make keycloak-import`.

### Health checks of the stack

Compose's health checks go through TLS: PostgreSQL with `pg_isready` over a `verify-full` connection to `database`, Redis with `redis-cli --tls` as `app`, Elasticsearch with `curl --cacert` as `app` against `https://localhost:9200`, whose answer must not be a red cluster. RabbitMQ's check, `rabbitmq-diagnostics ping`, uses the Erlang distribution. Keycloak's check is `curl --cacert` against `https://localhost:9000/health/ready`, the management port, which serves HTTPS with the same certificate and answers ready only after the database migrations and the realm import have finished (the main listener on 8443 opens about ten seconds earlier, which is why a TCP check is not enough). The image has no HTTP client of its own, so the build adds `curl` (see [Keycloak](#keycloak)).

## Database

- One database and one connection, as the role `app`, which owns the database and is not a superuser. Each module has its own schema, named after the module in snake case, and tables that belong to no module are owned by `Shared` ([ADR 0008](adr/0008-module-owned-schema-migrations-and-configuration.md)).
- Schema changes go through migrations only; `doctrine:schema:update` is never used, and no Messenger transport creates or alters its own table.
- A module's migrations live in `src/<Module>/Infrastructure/Persistence/Migrations` and are registered in the module's `config/packages/doctrine_migrations.yaml`. There is no root `migrations/` directory.
- `Shared` owns the schema `shared`, with the tables `shared.outbox` and `shared.failed_message` of the two Doctrine transports. Its migrations live in `src/Shared/Infrastructure/Persistence/Migrations` and are registered in `src/Shared/config/packages/doctrine_migrations.yaml`.
- `Customers` owns the schema `customers`, with the table `customers.customer`, and a non-unique index on `(created_at, id)` for the list. The column `lead_id` holds the identifier of the lead the customer came from, without a foreign key (B2). Its migrations are in `src/Customers/Infrastructure/Persistence/Migrations`.
- Keycloak's state is in a separate database, `keycloak`, owned by the role `keycloak`, which the init script creates on the first start of an empty volume. It is Keycloak's own: no migration of the application touches it, and `app` cannot connect to it.
- `Sales` owns the schema `sales`, with the table `sales.deal`, its primary key `deal_pkey` and three non-unique indexes: `deal_created_at_id_idx` on `(created_at, id)` for the list, `deal_customer_id_idx` on `customer_id` and `deal_owner_id_idx` on `owner_id` for the filters. The columns `customer_id` and `lead_id` hold identifiers of other modules' aggregates, without a foreign key (B2). The deal's value is the `jsonb` column `value`. Its migrations are in `src/Sales/Infrastructure/Persistence/Migrations`.
- The first migration of a module creates its schema. The generated `down()` does not drop it, so that statement is added by hand.
- Migrations are forward-only and safe to run against a live database.
- A connection that the server does not accept gives up after three seconds instead of the driver's default thirty, so a database outage fails requests fast instead of holding them.
- The uniqueness of active lead emails is enforced by a partial unique index in addition to the domain check. A violation of it becomes the failure of the domain check ([ADR 0020](adr/0020-unique-index-violations-become-domain-failures.md)).
- The index is declared with its `WHERE` clause written as PostgreSQL reports it, so that the schema comparison of `make migration` finds no difference.
- An email column is 254 characters long, the maximum length of an address. The read model formats timestamps in UTC whatever the time zone of the session.
- Identifiers are `uuid` columns. Timestamps are `timestamp with time zone`, to the second. Money is a `jsonb` column `{"amount": 150000, "currency": "EUR"}` ([ADR 0021](adr/0021-money-in-one-jsonb-column.md)).

## Messaging

The rules are in the [architecture document](03-architecture.md#communication-between-modules); the decisions in [ADR 0012](adr/0012-rabbitmq-behind-the-outbox.md) and [ADR 0013](adr/0013-wire-format-of-integration-events.md).

### Transports

| Transport | Backing | Carries |
| --- | --- | --- |
| (none) | In-process | Commands, queries and domain events: handled synchronously by the bus that received them |
| `outbox` | Doctrine, table `shared.outbox` | Integration events and module-private messages, from the commit until the relay has published them |
| `events` | RabbitMQ, the exchange `crm.events`; publishes only | Integration events and module-private messages on their way to the consumers |
| `<module>` | RabbitMQ, the queue `crm.<module>`; one per consuming module, declared in that module's `config/packages/messenger.yaml` (today `customers` and `sales`) | The integration events that module handles, and its own private messages (today `sales.deal_projection_due.v1` in `crm.sales`) |
| `failed` | Doctrine, table `shared.failed_message` | Messages that exhausted their retries or cannot be decoded, with the error that stopped them; an undecodable message keeps its original body and headers |

`event.bus` is the default bus: whatever a worker receives is dispatched there. The relay is woken by a PostgreSQL notification when a row is stored in the outbox, so an event leaves within moments of its commit.

### Broker topology

| Object | Name | Declared by | Properties |
| --- | --- | --- | --- |
| Exchange | `crm.events` | `Shared` | Topic, durable. The routing key is the event's name |
| Queue | `crm.<module>` | The consuming module | Durable, of the quorum type with `x-delivery-limit: -1`; bound to `crm.events` with the exact names of the events the module handles and of its own private messages |
| Exchange | `crm.delays` | `Shared` | Holds a failed message until its retry is due and returns it to the queue it failed in |

A module binds exact names, never a pattern: a pattern such as `leads.#` would deliver versions the module cannot read.

There is no dead-letter exchange for given-up messages: `failed` is the only place they go. That is why a queue is declared with `x-delivery-limit: -1`. A quorum queue otherwise drops a message silently once the broker has redelivered it as often as its default limit allows, and with no dead-letter exchange nothing would catch it.

The command `shared:messaging:setup`, also available as `make messaging-setup`, declares everything in this table from the application's configuration. The relay and the worker run it before they start. The relay declares the topology only when it starts, so the worker's run is what creates the queue of a module added to a stack that is already running; and a queue exists before the first event that should reach it is published. It tries every AMQP transport and reports all that failed at the end, and it can be repeated until a declaration changes: the broker's refusal of a changed declaration is the signal.

### Wire format

In the outbox and on the broker an integration event looks the same:

| Part | Content |
| --- | --- |
| Routing key | The event's name, for example `leads.lead_converted.v1` |
| Body | One JSON object in UTF-8: the event's properties under their own names |
| Header `type` | The event's name |
| Header `id` | A UUID v7 given when the event is published; the same on every redelivery |
| Headers `traceparent`, `tracestate` | The W3C Trace Context of the hop that sent the message |
| Header `retry-count` | Present only on a redelivery after a failed attempt |
| AMQP properties | `content_type` `application/json` and persistent delivery; `message_id` and `type` repeat the headers, and `app_id` is `crm` |

A reader ignores properties it does not know. A message with an unknown `type`, or a body that does not fit the event, goes to `failed` without a retry. The wire-format serializer is the default of every transport, so a module's transport cannot fall back to PHP serialization; only `failed` is internal and keeps Messenger's own.

### Retries and failures

| Where | Failure | What happens |
| --- | --- | --- |
| Relay | The broker cannot be reached or does not confirm the message | Retried without limit. The pause doubles from one second up to one minute. The event stays in the outbox |
| Relay | Any other error | Three retries after 1, 2 and 4 seconds, then `failed` |
| Relay | Killed while it holds a row | The row is claimed for at most 60 seconds (`redeliver_timeout` of `outbox`; Messenger's default is an hour), then another relay run takes it |
| Consumer | The handler throws | Three retries after 1, 2 and 4 seconds, on the module's own queue, then `failed` |
| Consumer | The handler throws a recoverable failure: a backing service it needs is away (today the projector of `Sales` while Elasticsearch cannot be reached, times out, answers 5xx or 429, or has no index alias) | Retried without limit, on the module's own queue. The pause doubles from one second up to the transport's `max_delay`, one minute. The message never reaches `failed`; while it waits in the delay exchange, the queue keeps flowing |
| Consumer | The message cannot be decoded | Moved to `failed` at once, without a retry, with its original body and headers |
| Consumer | No handler of the module takes the event | Moved to `failed` at once, without a retry |
| Consumer | Killed while it handles a message, or the failure cannot be stored because the database is away | The broker delivers the message again and it is handled again. A message that ends the worker every time therefore blocks its queue; it is never dropped |
| `messenger:failed:retry` | The retried message fails again | Stays in `failed`, as a new row with the newest error (`FailedMessageKeeper`). Messenger alone would delete it |

The relay publishes an event without the redelivery count and the delay of its own attempts, so a consumer's retries start from zero and the broker delivers the message at once. `FailedMessageKeeper` listens after Messenger's retry listener and its listener for the failure transport, so it sees the final decision on a retried message.

Every retry pause carries Messenger's random jitter of up to 10 percent, so the times above are approximate. A module's transport takes the same values (see below).

Messages in `failed` are inspected and retried with Messenger's `messenger:failed:show`, `messenger:failed:retry` and `messenger:failed:remove`, from `make sh`. A retried message takes the same path it took the first time: one that came from the outbox is relayed, one that came from a module's queue goes to that module's handlers.

### A module's transport

A consuming module declares its queue as a transport in its `config/packages/messenger.yaml`, named after the module in snake case. The example is the file of `Customers`, `src/Customers/config/packages/messenger.yaml`. `Sales` declares the same, with the transport `sales` and the queue `crm.sales`, with two differences: its `binding_keys` are `[leads.lead_converted.v1, sales.deal_projection_due.v1]`, the conversion and its own private message, and its `retry_strategy` adds `max_delay: 60000`, which caps the pause of the recoverable retries of its projector and leaves the three ordinary retries at 1, 2 and 4 seconds. Under `when@test` the module uses the test virtual host, as `Shared` does.

```yaml
framework:
    messenger:
        transports:
            customers:
                dsn: '%env(RABBITMQ_URL)%'
                retry_strategy: { max_retries: 3, delay: 1000, multiplier: 2 }
                options:
                    exchange: { name: crm.events, type: topic }
                    queues:
                        crm.customers:
                            binding_keys: [leads.lead_converted.v1]
                            arguments: { x-queue-type: quorum, x-delivery-limit: -1 }
                    delay: { exchange_name: crm.delays }
                    confirm_timeout: 5
                    auto_setup: false

when@test:
    framework:
        messenger:
            transports:
                customers:
                    options:
                        vhost: app_test
```

`auto_setup: false` is required: `shared:messaging:setup` declares the queue. `confirm_timeout` makes the worker wait until the broker has confirmed the copy of a message it sends for a retry, before it acknowledges the original. The application does not start when a module handles an integration event and declares no transport under its own name, or leaves the event's name out of `binding_keys`. The fixture consumer of the tests has the same transport, named `tests`, with shorter pauses (`config/packages/test/messenger.yaml`).

The worker consumes every transport except the three it excludes by name. A new transport therefore has to be either a queue of a module, which the worker then serves, or one that the exclusion list in the `worker` service of `compose.yaml` names.

### Worker processes

| Process | Service | Runs | Exists |
| --- | --- | --- | --- |
| Relay | `relay` | `shared:messaging:setup`, then `messenger:consume outbox` | From milestone M1b |
| Consumer worker | `worker` | `shared:messaging:setup`, a wait of up to a minute for Elasticsearch, `shared:search:setup` (a failure is reported and does not stop it), then `messenger:consume --all --exclude-receivers=outbox --exclude-receivers=events --exclude-receivers=failed`, so every module's queue | From milestone M4; the search setup from [ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md) |

A worker ends itself after an hour or when it has outgrown its memory limit, and is started again. More than one relay may run; they do not take the same row. Neither the relay nor a consumer keeps events in order (I4).

### In the test environment

The `test` environment uses the same transports as every other: the real outbox in `app_test` and the real broker in the virtual host `app_test`, and the real Elasticsearch under the alias `crm_test_sales_deals`. No worker process serves it. A test that needs the asynchronous leg runs the relay or a consumer in-process for a bounded number of messages; every other test stops at the outbox and asserts on what was stored there. See the [testing strategy](06-quality-standards.md#messaging-in-tests).

## Platform services

### Redis

Redis backs the `cache.app` pool and, on the same adapter, the pool `cache.api.oidc_discovery`, which keeps the identity provider's key set for ten minutes (the discovery document is not cached: it is fetched again whenever the keys expire) ([ADR 0014](adr/0014-redis-and-elasticsearch-ahead-of-need.md), [ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)). That pool is its first user, and it is in the path of every authenticated request: while Redis is away, each such request pays the bounds below and fetches the two documents from the provider again. The pool connects over TLS as the ACL user `app`, both taken from `REDIS_URL` by Symfony's Redis connection, with a timeout of one second for the connection and for each read, so a cache that does not answer costs a request one second at most; the framework then treats the entry as missing. `cache.system` stays in the container. Cache keys carry a prefix that includes the environment, so `dev` and `test` share the server without sharing entries. Redis keeps nothing on disk and evicts the least recently used keys at its memory limit: anything in it may disappear at any time.

### Elasticsearch

A single node with security on, TLS on HTTP and transport, its data on the named volume `elasticsearch_data`, so the index survives `make down` and `make up`. Its disk threshold is switched off: a development machine's disk is often fuller than the 85 percent at which Elasticsearch stops placing shards, which would leave the cluster red. The health check fails only on a red cluster: yellow is the normal state of a single node, whose replicas have nowhere to go.

**Clients.** `ElasticsearchClientFactory` in `Shared\Infrastructure\Elasticsearch` builds a client from `ELASTICSEARCH_URL`, the authority in `ELASTICSEARCH_CA_FILE` and a limit on the total time of every request. The authority is given to Symfony's HTTP client as `cafile`, because the client's own TLS options reach only an HTTP client it knows and the project hands it the tracing decorator; the factory refuses an empty one. The user and password in the URL become a `Basic` header, and the tracing decorator leaves them out of the span. There are two services, which a module's `Infrastructure` layer takes by autowiring:

| Service | Gives up after | Used for |
| --- | --- | --- |
| `Elastic\Elasticsearch\Client` | 1 second | The health check, the reads of a request, and the single writes of a projector. A slow cluster costs a request at most one second before the list falls back to PostgreSQL |
| `shared.elasticsearch.maintenance_client`, autowired as `Elastic\Elasticsearch\Client $maintenanceClient` | 60 seconds | Setting up and rebuilding an index: creating it, bulk writes, alias updates |

Both clients use a node pool that always resurrects the single node (`AlwaysResurrect`), so a node that failed is tried again on the next request instead of being marked dead. The factory sets the transport to zero retries after the build: `ClientBuilder` turns a retry count of 0 into the number of hosts, and the transport would then send every request twice. Each request is therefore one attempt, bounded by the client's limit.

**Index setup.** A module's index is never created by a write. A class of the module's `Infrastructure` that implements `Shared\Infrastructure\Elasticsearch\SearchIndexSetup` sets it up; the console command `shared:search:setup` (`make search-setup`) runs every such class and reports for each index whether it was created, is up to date or is outdated (`setUp()` returns a `SearchIndexOutcome`: the state and the number of documents written). A module's setup that creates its index also fills it from the module's tables. The `worker`, not the `relay`, runs the command when it starts, after `shared:messaging:setup` and after waiting up to a minute for Elasticsearch, and survives its failure: it logs it and consumes anyway. The projector then retries without limit, its pauses at most 60 seconds apart; when Elasticsearch comes back without an index, its writes fail on the missing alias and the list is served from PostgreSQL until `make search-setup` runs or the worker restarts. The command is safe to repeat.

**The deals index of `Sales`** ([ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md)):

| | |
| --- | --- |
| Alias | `crm_<environment>_sales_deals`: `crm_dev_sales_deals`, `crm_test_sales_deals`, the container parameter `sales.deals_index_alias`. The environment is part of the name, as it is part of the cache's key prefix, so `dev` and `test` share the cluster without sharing documents. Reads and writes go through the alias, which is the write index of exactly one concrete index |
| Concrete index | `<alias>_v<mapping version>` when the setup created it; `<alias>_v<mapping version>_<YmdHis>` when a rebuild did |
| Settings | One shard; `auto_expand_replicas: 0-1`, so a single node is green and a second node gets a replica; `max_result_window: 10000`; a normalizer `lowercase_keyword` |
| Mapping | `dynamic: strict`; `_meta.mapping_version`, today `1`. `id`, `customerId`, `ownerId`: `keyword` with the normalizer, because the filters accept a UUID in upper case and PostgreSQL compares UUIDs without regard to case. `stage`: `keyword`. `createdAt`: `date`. `leadId`, `title`, `valueAmount`, `valueCurrency`, `lossReason`, `updatedAt`, `closedAt`: kept in `_source`, not indexed. The field names are those of `DealView`, and timestamps keep the API's format |
| Document | The deal's current state, written with `version_type=external` and the deal's optimistic-lock version as `version`, and with `require_alias=true`. A version conflict counts as success. No write asks for a refresh: the index refreshes every second |
| Setup | When the alias is missing, creates `<alias>_v<mapping version>` without it, fills it at once from `sales.deal` with external versions, in bulks of 500, with the maintenance client, refreshes it, checks its `_meta.mapping_version`, and only then adds the alias; until then the list is served from PostgreSQL. A failed fill deletes the new index and rethrows the original failure. A `<alias>_v<mapping version>` without the alias, left by a setup that was killed, is filled again and then given the alias. The command prints e.g. `crm_dev_sales_deals: created, filled with 2 documents`. An alias whose index has an older `mapping_version` is reported as outdated |
| Rebuild | `sales:deals:reindex` (`make deals-reindex`): creates a new concrete index, fills it from `sales.deal` in chunks of 500 by identifier with bulk writes under the same versions, refreshes it, moves the alias to it atomically, writes every deal once more through the alias to bring in changes made meanwhile, and deletes the old index. It refuses to start while an index of the alias exists that the alias does not point to, unless `--discard-unfinished` deletes it first. It creates the alias when there is none. `rebuild()` returns, and the command prints, the number of deals the fill pass wrote |

A rebuild that fails while it fills, refreshes, checks the mapping (`_meta.mapping_version` of the new index must equal the code's, else `DealIndexNotAsCreated`) or swaps the alias deletes the new index and rethrows. The swap re-reads the indexes the alias points to and removes all of them in one atomic update. A failure after the swap, in the catch-up pass or in the deletion of the old index, leaves the old index and rethrows; the next rebuild then refuses to start without `--discard-unfinished`.

A change to the mapping raises `mapping_version` and is completed by `make deals-reindex` in the same deployment: the old index refuses documents with fields it does not know. Messages that ended in `failed` because of a refused document are superseded by the rebuild and can be removed.

After Elasticsearch has lost its data, `make search-setup` (or the worker's next start) restores the index: the setup creates it and fills it from `sales.deal`, so the list is complete again without a manual rebuild. Until then the list is read from PostgreSQL while the alias is missing, and the projector's messages wait in their retries. `make deals-reindex` stays for a mapping change and for a repair.

### RabbitMQ

One broker with two virtual hosts, `app` and `app_test`, reached over TLS on 5671. The management interface is at `https://localhost:15671` (`RABBITMQ_MANAGEMENT_PORT`), published on the host's loopback interface only, with a certificate of the stack's authority (`docker/local/ca.crt`); the user is `app`, with `RABBITMQ_PASSWORD`, and its tag `management` shows its two virtual hosts and nothing else. The Prometheus plugin exposes the broker's metrics to the collector over TLS on 15691. Users, virtual hosts and permissions come from the definitions that `make credentials` renders, loaded at every boot. Queues and messages are durable and live on a named volume.

### Keycloak

The identity provider of the development stack and of CI ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)). A deployment brings its own provider and names it in the four `OIDC_*` settings; nothing in the application is specific to Keycloak.

**Image and start.** `docker/keycloak/Dockerfile` builds on `quay.io/keycloak/keycloak:26.8.2`, the newest stable release when it was written, and runs `kc.sh build` for PostgreSQL with the health endpoints on, so the service starts with `start --optimized --import-realm`. It follows the pattern of Keycloak's container guide for extra packages: a first stage on `registry.access.redhat.com/ubi9:9.8` installs `curl` into a root filesystem with `dnf --installroot`, and the Keycloak image copies that over itself. The UBI stage exists at build time only. `KC_DB=postgres` is set at run time too, because `kc.sh import` otherwise rebuilds the server for the default database and cannot use the PostgreSQL URL. Its settings come from `compose.yaml`: the database URL with `sslmode=verify-full`, the user `keycloak` and `KEYCLOAK_DATABASE_PASSWORD`; HTTPS on 8443 with the certificate and key from `/run/credentials/tls/`, TLS 1.3 only, HTTP off; the bootstrap administrator `admin` with `KEYCLOAK_ADMIN_PASSWORD`; and `KEYCLOAK_TOOLS_CLIENT_SECRET`, which the realm file names as a placeholder. The health check asks `/health/ready` on the management port over HTTPS with the authority of the stack; no plain HTTP listener is opened.

**Host names and the issuer.** The frontend URL is `https://localhost:${KEYCLOAK_PORT:-8443}` (`KC_HOSTNAME`), and the backchannel follows the address a request came to (`KC_HOSTNAME_BACKCHANNEL_DYNAMIC=true`). A browser or tool on the host therefore uses `https://localhost:8443`, where the admin console is at `/admin/` (trusting `docker/local/ca.crt`); a container uses `https://keycloak:8443`, where the discovery document names `https://localhost:8443/realms/crm` as the `issuer` and `https://keycloak:8443/...` as the `jwks_uri` and the `token_endpoint`. Every token carries the same `iss`, wherever it was requested, and the API compares it with `OIDC_ISSUER` while it fetches keys from `OIDC_DISCOVERY_URL`.

**The realm `crm`**, imported from `docker/keycloak/realm/crm.json` on the first start, and replaced from it by `make keycloak-import`. Its state, the signing keys included, lives in the database `keycloak`, so a restart keeps the keys the API has cached.

| Element | Settings |
| --- | --- |
| Realm | HTTPS required for every client; no self-registration; access tokens live 300 seconds; signed with ES256 by a generated ECDSA P-256 key |
| Client scope `crm-api` | Adds `crm-api` to the `aud` of the access token, not of the ID token |
| Signing keys | An ECDSA P-256 provider (`ecdsa-generated`) signs access tokens; an `hmac-generated` HS256 provider exists because Keycloak signs refresh tokens with it, and the API refuses such tokens |
| Client `crm-tools` | Confidential, its secret from `KEYCLOAK_TOOLS_CLIENT_SECRET`; client credentials only, through its service account (no browser login, no password grant); default scope `basic`, which carries `sub`; `crm-api` as an optional scope, requested with `scope=crm-api` |
| Service account of `crm-tools` | A fixed UUID v7 as its `id`, the `sub` of every token of `crm-tools` on every clone |

There are no human users: every token of the stack is a token of `crm-tools`, requested by `make token`, the tests, `api-fuzz` and `prod-check`.

**Signing keys.** The API keeps the provider's keys for ten minutes (`cache.api.oidc_discovery`): the handler takes the lifetime of an entry from the `Cache-Control` or `Expires` header of the key set and uses an hour when there is none, and Keycloak sends `Cache-Control: no-cache`, so the channel wraps the pool in `FixedLifetimeCache`, which sets 600 seconds whatever the headers say. A new key must therefore be published before it signs: add it with a lower priority than the current key, wait more than ten minutes, raise its priority, and disable the old key after another five minutes. After an emergency rotation, or `make keycloak-import`, `bin/console cache:pool:clear cache.api.oidc_discovery` makes the API fetch the keys at once.

### Health

`/health` reports one check per backing service; the answer and the rules are in the [API document](04-api.md#operations). Each check is a class in `Shared\Infrastructure\Health` that implements `HealthCheck`, and each writes the cause of a failure to the log.

The identity provider's check, `IdentityProviderHealthCheck`, reads the discovery document at `OIDC_DISCOVERY_URL` with an HTTP client of its own, which trusts `OIDC_CA_FILE` and gives up after one second, and fails when the document's `issuer` is not `OIDC_ISSUER`: a provider reachable under one name and issuing tokens under another shows on `/health` instead of as 401s.

**What the token handler does.** It checks `iat`, `nbf` and `exp` against the `clock` service with no drift allowed, so the clocks of the API and of Keycloak must agree to the second (they share the host's in the stack). It logs on the `app` channel, because the bundle hands it the default logger, and at the level `error` both a refused token and a failure to fetch the provider's keys, each with the exception's message and trace, never the token. A refused token is the client's fault and `BearerChallenge` already records it at `info` with its reason, so the processor `RefusedTokenDemotion` turns the handler's record of it, recognised by its exact message, into a `debug` record without the trace, which `prod` does not write; a failure to fetch the keys stays an `error` with its trace, because the API cannot authenticate anyone until the provider answers. A channel threshold would not tell the two apart. If an upgrade of the bundle changes that message or the channel, `AuthenticationLogsTest` fails. The user id of a request reaches the server span as `user.id`, from the incubating semantic-conventions namespace, which is where the constant lives.

The RabbitMQ check reads `RABBITMQ_URL` through `BrokerUrl` (`Shared\Infrastructure\Messaging`), which interprets it as the transport does: scheme, default port 5671 for `amqps` and 5672 for `amqp`, user, password, virtual host, `cacert` and `verify`. It first opens a socket, over TLS verified against the same authority and host name when the URL is `amqps`, sends the AMQP greeting and waits one second for the broker's first byte, because the handshake timeout of `ext-amqp` is fixed at 12 seconds and no option changes it; the TLS handshake falls within the same second. A broker that answers the greeting and then hangs is not covered by the one-second bound. Every probe ends with a warning in the broker's log about a client that closed its connection, because the greeting is not followed by a handshake.

Every check fails as well when the service's certificate cannot be verified or does not name the host the URL uses.

## Observability

Decided in [ADR 0016](adr/0016-observability-with-opentelemetry.md). All of the code is in `App\Shared\Infrastructure\Telemetry`; `Domain`, `Application` and `Contracts` know nothing of it.

### Logs

Monolog writes one JSON object per record to stderr, in `dev` and `prod`. In `test` records go to a file under `var/log/` and nothing is written to the console. A processor adds `trace_id` and `span_id` of the active span to every record, so a log line can be matched to its trace. Caddy writes its own logs as JSON as well. The project defines no log channel of its own.

A record carries no user identifier: the trace it points to does. The firewall's record of a successful authentication would name the representative through its token, so the processor `AuthenticatedTokenRedaction` replaces any token in the context of a record on the `security` channel by the token's class, before any handler sees the record. The `Authorization` header and the token are never written: the application logs no headers, a refused token is logged by its reason only, and Caddy redacts `Authorization` in its access log because the Caddyfile leaves `log_credentials` off.

### Traces

| Seam | Span |
| --- | --- |
| HTTP request | A server span named by method and route. It continues the `traceparent` of an incoming request. An authenticated request adds `user.id`, the token's subject, a pseudonymous identifier. `/health` is not traced |
| Buses | `command <Name>`, `query <Name>`, `event <Name>`, one per dispatch |
| Outbox | `store <event name>` when an integration event or a module-private message is published |
| Relay | `relay <event name>`, and under it `publish <event name>` |
| Consumer | `process <event name>` |
| Database | A client span per statement, with the statement and without its parameter values |
| Elasticsearch | A client span per request |

The trace context travels in the headers `traceparent` and `tracestate` of the message, through the outbox row and the broker. Each sending hop writes its own span there and each receiving hop continues from it. One trace therefore shows the HTTP request, the command, the stored event, the relay, the publication, the consumer and the command the consumer dispatched. A change to a deal continues further: the stored `sales.deal_projection_due.v1`, its relay, the projector's `process` span, its database read and its request to Elasticsearch. How far the deals projection lags shows as the depth of `crm.sales` and of its delay queues; a list that was read from PostgreSQL instead of the index leaves a warning in the log, with its `trace_id`.

Spans are exported at the end of each request and console command, and after each worker message has been acknowledged. At most 2048 spans wait for an export; further ones are dropped.

A failed span carries the class of the exception and, for a database error, its SQLSTATE. It never carries the message, because PostgreSQL puts the values of a row into it. The message is in the log record with the same `trace_id`.

### Metrics

| Source | Scraped from | Shows |
| --- | --- | --- |
| Caddy and FrankenPHP | A metrics listener of the `php` service inside the Compose network | Request rate, duration and status; PHP threads |
| RabbitMQ | Its Prometheus plugin, over TLS on 15691, verified against the stack's authority | Queue depth, publish and delivery rates, connections |
| PostgreSQL | An exporter built into the collector, connected to `app` as the role `monitor` with `sslmode=verify-full` | Connections, transactions, table statistics, among them the size of `shared.outbox` |
| Spans | Derived by the collector from the traces | Rate, errors and duration per route, command, query and consumer |

PHP itself records no metrics.

### Collection

Grafana Alloy is the only collector. It receives OTLP over HTTP from the application, scrapes the sources above, and tails the logs of the containers of this Compose project, and only those, through the Docker socket. It drops log lines older than 30 minutes, so that a container that has run for days does not replay its history, which Loki would reject. It sends traces to Tempo, metrics to Prometheus and logs to Loki. Its configuration and those of the three stores are in `docker/observability/`. It mounts the directory `public` of the volume `credentials`, which holds the authority's certificate only; the traffic inside the profile is plain, because the profile is for development only.

Grafana is provisioned from files: the data sources Prometheus, Loki and Tempo, linked so that a log line opens its trace and a trace its logs, and the dashboard "Platform overview" with the HTTP, PHP, PostgreSQL, outbox, RabbitMQ and span figures and the recent warnings and errors. Nothing is configured by hand in the interface, and nothing made there is kept.

The Docker socket gives the collector's container access to the Docker daemon. The profile is for development and is not a template for a deployment.

### Switching it on

Telemetry export is off by default: `OTEL_SDK_DISABLED` is `true`, the tracer does nothing, and no connection to a collector is attempted. `make up-observability` starts the profile and sets the variable to `false` for the application's containers. Grafana is then at `http://localhost:3000` (`GRAFANA_PORT`), without a login. Loki needs about half a minute after the start before it takes logs. The test suite forces export off whatever the container's environment says, so tests never need a backend. Logs are written to stderr in either case.

## Continuous integration

A GitHub Actions workflow starts the default stack with `make up`, which creates the passwords, the authority and the certificates of the run and starts Keycloak with the realm, and runs `make compose-check`, `make install`, `make qa`, `make infection`, `make migrate` (the development database), `make api-fuzz`, `make prod-check` and `make audit` on every push and pull request. The observability profile is validated but not started. When a step fails, the workflow prints the stack's logs with `make logs FOLLOW=no`. The same commands run locally, so CI never fails for a reason that cannot be reproduced on a developer machine.
