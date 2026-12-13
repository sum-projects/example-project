# 0034. Stateless authentication of the Api channel as an OIDC resource server

Status: Accepted (2026-12-12). Replaces in part [0019](0019-value-objects-of-the-shared-kernel.md): `SalesRepId` accepts any RFC 9562 UUID. Gives Redis of [0014](0014-redis-and-elasticsearch-ahead-of-need.md) its first user, adds an optional check to [0015](0015-health-reports-every-backing-service.md), a security scheme and an authenticated fuzzer to [0025](0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md), and Keycloak to the model of [0033](0033-credentials-and-tls-for-the-backing-services.md).

## Context

Milestone M6, part 3: stateless authentication. Until now every route of the `Api` channel was open, and the product said that authentication would come in the last milestone ([product overview](../01-product-overview.md#users)): one role, the sales representative, and every authenticated user may perform every operation.

The user decided on 2026-12-12:

- The API is an **OIDC resource server**. It verifies JWT access tokens offline, against the keys the provider publishes (JWKS), with Symfony's `access_token` authenticator and its `oidc` token handler.
- **Keycloak runs in the Compose stack** as the identity provider, with its realm imported from a file in the repository.
- The token's `sub` becomes a `SalesRepId`.
- [ADR 0033](0033-credentials-and-tls-for-the-backing-services.md) applies to Keycloak: its own certificate from the local authority, HTTPS only, an administrator password per clone, its database with TLS and least privilege. One exception, as for Elasticsearch: Keycloak reads its database password, its bootstrap administrator's password and the client secret it substitutes into the realm from its environment, where `docker inspect` shows them for the container's lifetime; Keycloak takes no file for them other than a configuration keystore, which would add a keystore and its own password to the credentials.

On the same day the user chose, among the variants this record proposed: the two packages below; Keycloak's state in PostgreSQL with a role and a database of its own; `/health`, `/api/doc.json` and the Swagger UI in development left public; a `SalesRepId` that accepts any RFC 9562 UUID; no representative derived from the token; channel tests that sign their own tokens, with one test against the real Keycloak; and a single machine client in the realm, without human users.

Facts that shape the design:

- `symfony/security-bundle` is not installed (`composer.json`, `config/bundles.php`). The `oidc` handler of Symfony's security component verifies a JWS with `web-token/jwt-library`, checks the signature against a key set for the configured algorithms, then `exp`, `iat` and `nbf` against the `clock` service, the audience and the issuer, and takes the user identifier from a claim (`sub` by default). Since Symfony 7.3 it can find the key set by OIDC discovery (`.well-known/openid-configuration`, then `jwks_uri`) and keep both documents in a cache pool; its HTTP client is the framework's `http_client` with the discovery URL as `base_uri`. These were read in the documentation of the 7.x line; the package is not in `vendor/`, so the implementation confirms each against the installed 8.1 code (`bin/console config:dump-reference security`) before relying on it, and reports any difference.
- `SalesRepId` extends `Identifier`, which accepts only a UUID v7 ([ADR 0019](0019-value-objects-of-the-shared-kernel.md)). Keycloak gives a user it creates a random UUID v4; a user or service account declared in an imported realm keeps the `id` the file gives it.
- Keycloak's issuer (`iss`) is the frontend URL of the server. A container reaches Keycloak as `https://keycloak:8443`, a browser on the host as `https://localhost:8443`; if the issuer followed the URL a request used, tokens obtained from the host and tokens checked inside the network would disagree. Keycloak's hostname options (v2) separate the frontend URL from the backchannel: with `hostname` set to a full URL and `hostname-backchannel-dynamic` on, `iss` and the browser-facing endpoints use the configured URL, and the backchannel endpoints (`token_endpoint`, `jwks_uri`) follow the address the request came to.
- `ApiTestCase` fixes the clock at `LeadMother::CAPTURED_AT` for every channel test. A real token is issued at the real time, so under the mocked clock its `iat` lies in the future and the handler refuses it.
- The default `http_client` service has no user in the application today: the Elasticsearch factory builds its own client.

## Decision

### Packages

`symfony/security-bundle` `8.1.*` and `web-token/jwt-library` `^4.3`. Composer resolves with them `symfony/security-core`, `symfony/security-http`, `symfony/security-csrf` and `symfony/password-hasher` (8.1), `spomky-labs/pki-framework`, and `web-token/jwt-rsa15` and `web-token/jwt-unsecured`. The last two bring the algorithms `RSA1_5` and `none` into `vendor/`; neither can verify a token here, because the handler's algorithm manager holds only what `algorithms` names, `ES256`, and a test sends a token with `alg` `none` to prove it. The bundle is registered for every environment. Its Flex recipe would write `config/packages/security.yaml` and `config/routes/security.yaml`; neither is kept: the configuration of the channel lives in `src/Delivery/config/packages/security.yaml`. No package brings a client of a backing service, so the fence of [ADR 0018](0018-only-infrastructure-names-backing-service-clients.md) does not change.

### The firewall

One firewall, `api`, in `src/Delivery/config/packages/security.yaml`:

| Setting | Value |
| --- | --- |
| `pattern` | `^/api/v1(?:/|$)`, so that `/api/v1` itself is covered |
| `stateless` | `true`: no session, no cookie |
| `provider` | `App\Delivery\Api\Security\RepresentativeProvider` |
| `access_token.token_extractors` | `header` only: the token travels in `Authorization: Bearer`, never in the query string or the body |
| `access_token.token_handler.oidc` | `claim: sub`; `audience: '%env(OIDC_AUDIENCE)%'`; `issuers: ['%env(OIDC_ISSUER)%']`; `algorithms: [ES256]`; `discovery.base_uri: '%env(OIDC_DISCOVERY_URL)%'`, `discovery.cache` the pool `cache.api.oidc_discovery` |
| `access_token.failure_handler` | `App\Delivery\Api\Security\BearerChallenge` |
| `entry_point` | `App\Delivery\Api\Security\BearerChallenge` |
| `access_control` | `^/api/v1(?:/|$)` requires `IS_AUTHENTICATED` |

Public, outside the firewall: `/health`, `/api/doc.json` and, in development only, the Swagger UI at `/api/doc`. The description is the contract a client needs before it has a token, and it reveals nothing the routes do not; `/health` is read by probes that hold no token.

Routing runs before the firewall, so a path that matches no route under `/api/` still answers 404 and a wrong method 405, without a token. Every other answer of a route under `/api/v1/` needs a valid token first: an unauthenticated request with a malformed body or path identifier gets 401, not 400, 415 or 422.

### Token validation

| Rule | Value |
| --- | --- |
| Signature | ES256 only. Keycloak's realm signs with an ECDSA P-256 key, the curve of [ADR 0033](0033-credentials-and-tls-for-the-backing-services.md); `none`, the HMAC algorithms and RS256 are refused, which closes algorithm confusion and refuses Keycloak's refresh tokens, which it signs with HMAC |
| Issuer | Exactly `OIDC_ISSUER`, in development `https://localhost:8443/realms/crm` |
| Audience | `OIDC_AUDIENCE`, `crm-api`, must be among `aud`. Keycloak puts it there only when a client asks for the scope `crm-api` (see the realm) |
| Time | `exp`, `iat` and `nbf` against the `clock` service, with no drift: the installed handler applies none (0 seconds). Keycloak and the application share the host's clock in Compose; a deployment keeps its clocks synchronised to the second |
| Subject | `sub` must be a valid `SalesRepId`, a UUID of any version, or the request is refused as an invalid token |

No call to the provider happens per request: no introspection and no userinfo. A token stays valid until it expires even if its user is disabled meanwhile; the access token lifetime, five minutes, bounds that.

**Keys and their cache.** Discovery reads `OIDC_DISCOVERY_URL` + `.well-known/openid-configuration`, then its `jwks_uri`. The installed handler keeps only the key set in a cache, not the discovery document: when the keys expire it fetches both again. The cache is the pool `cache.api.oidc_discovery`, declared in `src/Delivery/config/packages/framework.yaml` on the adapter of `cache.app`, so in Redis, with a `default_lifetime` of 600 seconds. The handler sets the lifetime of the entry itself, from `Cache-Control: max-age` or `Expires` of the key set and an hour when there is neither, and Keycloak sends `Cache-Control: no-cache`; the pool's lifetime would therefore never apply. `App\Delivery\Api\Security\FixedLifetimeCache` wraps the pool, is the cache the firewall names, and sets 600 seconds after the handler's callback, whatever the headers say. Redis is shared by every replica of the API, so one `bin/console cache:pool:clear cache.api.oidc_discovery` makes all of them fetch the keys again, which is what an emergency revocation of a signing key needs. While Redis is away the pool degrades to misses: every request fetches the two documents again (each bounded as below) and pays Redis's one-second bounds, and `/health` reports `degraded`.

**Rotation.** A key that signs a token must have been published for longer than the cache lifetime. In Keycloak: add the new ECDSA key with a lower priority than the current one (it is active, so published, but does not sign), wait more than ten minutes, raise its priority above the old one, and disable the old one after a further token lifetime. An emergency rotation clears the pool right after the new key signs.

**The HTTP client of discovery.** The framework's default HTTP client, which discovery derives from, gets `default_options` in `src/Delivery/config/packages/framework.yaml`: `cafile: '%env(OIDC_CA_FILE)%'`, `timeout: 2`, `max_duration: 2`. It has no other user. A future user of the default client that calls another host defines a scoped client of its own instead of inheriting the provider's authority.

### Issuer inside and outside the network

Keycloak's frontend URL is `https://localhost:${KEYCLOAK_PORT:-8443}` (`KC_HOSTNAME`), with `KC_HOSTNAME_BACKCHANNEL_DYNAMIC=true`:

- A browser or a tool on the host uses `https://localhost:8443` for everything: the admin console, the account pages, discovery. The certificate names `localhost`, and the host trusts `docker/local/ca.crt`, as for the other services.
- A container uses `https://keycloak:8443`. The discovery document it receives names `https://localhost:8443/realms/crm` as `issuer` and `https://keycloak:8443/...` as `jwks_uri` and `token_endpoint`.
- Every token carries `iss` `https://localhost:8443/realms/crm`, wherever it was requested. The API compares it with `OIDC_ISSUER` and fetches keys from `OIDC_DISCOVERY_URL`, `https://keycloak:8443/realms/crm/`, so neither URL has to be reachable from the other side.

The implementation verifies first that a token requested at `https://keycloak:8443` carries the configured frontend URL as `iss`. Should the installed Keycloak derive the issuer from the request instead, the fallback is a fixed frontend URL inside the network, `KC_HOSTNAME=https://keycloak:8443` with `KC_HOSTNAME_ADMIN=https://localhost:8443` for the console, and tokens obtained only from inside the network (which `make token` does anyway); that change is reported, not made silently.

### The authenticated user

`App\Delivery\Api\Security\AuthenticatedRepresentative` implements Symfony's `UserInterface`: it holds the representative's `SalesRepId`, answers its string as the user identifier, and has the single role `ROLE_SALES_REPRESENTATIVE`. `RepresentativeProvider` builds it from the subject the handler passes, through `SalesRepId::fromString`; a subject that is not a valid `SalesRepId` becomes an authentication failure, so a 401. The provider implements Symfony's `AttributesBasedUserProviderInterface`, which receives the token's claims, and refuses to refresh a user, because nothing is stored between requests. If the installed version passes the claims differently, the provider is adapted and the deviation reported; the behaviour above stays.

There is no authorization beyond authentication: the product has one role and puts roles, permissions and teams out of scope. The channel therefore never answers 403, and the description documents none.

**The subject and the UUID version.** `SalesRepId` accepts any RFC 9562 UUID in canonical form (any version from 1 to 8, the RFC variant), in either case, and keeps it in lower case. It names a person whose identity the provider owns, not an aggregate whose identifier the application generates: D4 and ADR 0005 are about the latter, and every other identifier keeps accepting only a UUID v7. This replaces ADR 0019 for `SalesRepId` only. In the code:

- `Identifier` keeps `fromString` final and asks an overridable `protected static function accepts(string $canonicalLowerCase): bool`, which answers for a UUID v7; `SalesRepId` overrides it for any RFC 9562 UUID.
- A refused value raises `InvalidIdentifier::becauseNotAUuid()` for `SalesRepId` and `becauseNotAUuidV7()` for the rest, both with the code `invalid-identifier`. The final `fromString` asks a second overridable hook, `protected static function refusal(): InvalidIdentifier`, for the failure to raise.
- The nil and the max UUID are refused: their version (0, f) and variant are outside the rule.
- `ownerId` in `AssignLeadOwner`, `ListLeads` and `ListDeals` is constrained by `Assert\Uuid` without `versions` (strict, every RFC version), and the request DTOs describe it with a pattern of any UUID, a new `OpenApi\Uuid` beside `UuidV7`.
- The columns are `uuid`, the deals index keeps `ownerId` as a keyword, and `LeadConvertedV1` carries it as a string: nothing is migrated and no event changes its schema.

The realm's service account still carries a UUID v7, which is a UUID like any other.

**The acting representative** is unchanged. No endpoint derives a representative from the token; `POST /leads/{id}/assign` still names the owner in its body, because assigning someone else is the normal case and no rule depends on who acts. The token identifies the caller to the channel and to the traces, nothing more.

### Answers 401

`BearerChallenge` implements Symfony's `AuthenticationEntryPointInterface` (no token) and `AuthenticationFailureHandlerInterface` (a token that fails). Both answer through `JsonReply::problem` and `JsonReplyRenderer` ([ADR 0026](0026-json-replies-through-the-shared-kernel.md)), with a `Problem` that `ProblemFactory::unauthorized(string $instance, string $detail)` builds:

| Case | `WWW-Authenticate` | `detail` |
| --- | --- | --- |
| No `Authorization: Bearer` header (none, or another scheme) | `Bearer realm="crm-api"` | `The request carries no access token.` |
| A token that is malformed, signed with an unknown key or algorithm, expired, not yet valid, of another issuer or audience, or whose subject is not a `SalesRepId` | `Bearer realm="crm-api", error="invalid_token"` | `The access token is invalid or has expired.` |

`type` is `about:blank`, `title` `Unauthorized`, `status` 401, `instance` the path, as for every error of the channel without a failure code ([ADR 0022](0022-request-mapping-and-problem-details-in-the-api-channel.md)). The answer never says why a token failed, and `WWW-Authenticate` has no `error_description`. The reason is logged at the level `info`, by `BearerChallenge`, as the exception's class and message, never the token or its claims: a refused request is not a defect. The installed token handler itself logs every refused token at the level `error` on the `security` channel, with the message and trace of the exception and never the token; that record is not ours to lower here, and a deployment that wants refusals out of its error logs raises the level of that channel in the Monolog configuration (proposed, not done).

### OpenAPI

`src/Delivery/config/packages/nelmio_api_doc.yaml` declares `components.securitySchemes.bearerAuth` (`type: http`, `scheme: bearer`, `bearerFormat: JWT`, a description that names the issuer's discovery and the scope `crm-api`) and a top-level `security: [{bearerAuth: []}]`, which every operation under `/api/v1/` inherits. A new attribute, `App\Delivery\Api\OpenApi\UnauthorizedResponse`, describes the 401: `application/problem+json` with the schema of `Problem` and a required `WWW-Authenticate` header. Every controller's `__invoke` carries it. The Swagger UI in development offers "Authorize" for a bearer token; `make token` prints one.

### Keycloak in the stack

**Image.** `quay.io/keycloak/keycloak:26.8.2`, the newest stable tag when implemented. `docker/keycloak/Dockerfile` builds from it and runs `kc.sh build --db=postgres --health-enabled=true`, so the service starts with `start --optimized --import-realm` instead of rebuilding at every start; `KC_DB=postgres` is set at run time as well, or `kc.sh import` rebuilds for the default database. The image has no HTTP client, so a first build stage on `registry.access.redhat.com/ubi9:9.8` installs `curl` into a root filesystem, as Keycloak's container guide describes for extra packages, and the Keycloak image copies it over itself; that stage is the only other base image, and exists at build time only. The realm also declares an HS256 key provider, because Keycloak signs refresh tokens with it; the API refuses those tokens.

**TLS and listeners.** HTTPS only on 8443, TLS 1.3 (`KC_HTTPS_PROTOCOLS=TLSv1.3`), plain HTTP off (`KC_HTTP_ENABLED=false`); the certificate and key from `/run/credentials/tls/keycloak.crt` and `keycloak.key`. The management interface (port 9000, health) inherits the TLS settings and is not published. 8443 is published on `127.0.0.1:${KEYCLOAK_PORT:-8443}`.

**Credentials.** `make credentials` issues the certificate `keycloak` like the others (`DNS:keycloak`, `DNS:localhost`, `IP:127.0.0.1`, `serverAuth`, its key `root:0`, mode 0640, because Keycloak's user is in group 0) into the directory `keycloak` of the volume `credentials`, which only Keycloak mounts, at `/run/credentials`; it writes `KEYCLOAK_REVISION` to `docker/local/revisions.env`. Three new values in `docker/local/credentials.env`:

| Variable | Account |
| --- | --- |
| `KEYCLOAK_ADMIN_PASSWORD` | The bootstrap administrator `admin` of the realm `master` (`KC_BOOTSTRAP_ADMIN_USERNAME`, `KC_BOOTSTRAP_ADMIN_PASSWORD`), created on the first start of an empty database |
| `KEYCLOAK_DATABASE_PASSWORD` | PostgreSQL role `keycloak` |
| `KEYCLOAK_TOOLS_CLIENT_SECRET` | The secret of the confidential client `crm-tools` |

The Makefile adds a value for every name that `docker/local/credentials.env` lacks and never changes one that exists, so a clone made before this change gets the three new ones on its next `make`.

**Storage.** PostgreSQL. The init script creates the role `keycloak` (`LOGIN`, not a superuser, no `CREATEDB` or `CREATEROLE`) and the database `keycloak` it owns, with `CONNECT` revoked from `PUBLIC`; its password is the rendered file `database/keycloak_password`. Keycloak connects with `jdbc:postgresql://database:5432/keycloak?sslmode=verify-full&sslrootcert=/run/credentials/tls/ca.crt`. `app` cannot connect to `keycloak` and `keycloak` cannot connect to `app` or `app_test`. A clone with an existing `database_data` removes it once, as for ADR 0033, because the init script runs only on an empty volume. Keys, the realm and the administrator survive restarts, so the keys the API cached stay valid.

**The realm**, `docker/keycloak/realm/crm.json`, mounted read-only at `/opt/keycloak/data/import/crm.json`. `--import-realm` imports it when the realm does not exist and leaves an existing one alone; `make keycloak-import` replaces it from the file. Secrets are placeholders that Keycloak fills from its environment (`${KEYCLOAK_TOOLS_CLIENT_SECRET}`); nothing secret is committed.

| Element | Content |
| --- | --- |
| Realm `crm` | `sslRequired: all`; no registration; access token lifetime 300 seconds; default signature algorithm `ES256` with a generated ECDSA P-256 key |
| Client scope `crm-api` | An audience mapper that adds `crm-api` to the access token's `aud`, and nothing to the ID token |
| Client `crm-tools` | Confidential, secret from the environment; service account on (client credentials); standard flow, implicit flow and direct access grants off; default scope `basic` (which carries `sub`); `crm-api` as an **optional** scope, so a token is for the API only when the client asks for `scope=crm-api` |
| Service account of `crm-tools` | A user with a fixed UUID v7 as `id`, so `sub` is the same on every clone |

There are no human users and no interactive login in the stack: every token in development and CI comes from `crm-tools` by client credentials.

**Health.** Compose's check is `curl --cacert /run/credentials/tls/ca.crt https://localhost:9000/health/ready`, on the management port, which serves HTTPS with the same certificate. It answers only after the database migrations and the realm import have finished, which a TCP connection to 8443 does not show: that listener opens about ten seconds earlier on an empty database. `make up --wait` therefore returns once tokens can be issued.

### `make` targets

| Target | Does |
| --- | --- |
| `token` | Prints an access token of `crm-tools` with the scope `crm-api`, requested by `curl` inside the `php` container against `https://keycloak:8443`, verified against `OIDC_CA_FILE`, with the client's credentials passed on standard input, never as an argument. Use: `curl -H "Authorization: Bearer $(make -s token)" ...` |
| `keycloak-import` | Stops Keycloak, runs `kc.sh import --file /opt/keycloak/data/import/crm.json --override true` in a one-off container of the service, starts it again and waits for it, then clears `cache.api.oidc_discovery` in the `dev` environment: the realm comes back from the file, with new keys |
| `api-fuzz` | See below |
| `prod-check` | See below |

### Tests

- **Channel tests sign their own tokens.** In the `test` environment the framework's `http_client` is replaced, in `config/services_test.yaml` ([ADR 0017](0017-test-only-wiring-in-the-application-configuration.md)), by the fixture `App\Tests\Fixture\Security\TestIdentityProvider`. It answers the two discovery requests: a discovery document whose `issuer` is `OIDC_ISSUER`, and a key set that holds the real realm's keys, fetched from Keycloak's `jwks_uri` through a client of its own that trusts `OIDC_CA_FILE`, plus the public half of a test key. `App\Tests\Support\Security\TestTokens` creates that ES256 key once per process, in memory, and signs tokens with chosen claims around the mocked clock. The handler, the claim checks, the provider and the cache are the production ones; only the transport of the two documents is a double.
- `ApiTestCase` sends a valid test token with every request unless a test asks for none, so existing channel tests change in their base class only.
- One channel test proves the real path end to end: it restores the real clock (`self::mockTime(false)`), requests a token of `crm-tools` from Keycloak by client credentials (the secret reaches PHPUnit through the environment of `make test`), and is answered 200.
- Every other path is a locally signed token: none, another scheme, malformed, unknown key, `alg` `none` and HS256, expired, not yet valid, another issuer, another audience, a subject that is not a `SalesRepId`. Each is a 401 with the problem and the `WWW-Authenticate` of its case. A token of `crm-tools` requested without the scope `crm-api` is refused for its audience.
- One test lists every route under `/api/v1/` from the router and asserts that each answers 401 without a token; another that `/health` and `/api/doc.json` answer without one; another that the description declares `bearerAuth`, the top-level `security` and a 401 on every operation.
- Integration tests prove Keycloak the way ADR 0033 proves the other services: it refuses plain HTTP, a client that trusts another authority, and a name its certificate does not carry; its discovery document names `OIDC_ISSUER` as `issuer`; its keys are ES256; a token of `crm-tools` carries `crm-api` in `aud` only with the scope; and the health check of the identity provider passes against it and fails against a server that does not answer.

### `make api-fuzz`

Schemathesis authenticates through a hook, `docker/schemathesis/hooks.py`, loaded with `SCHEMATHESIS_HOOKS`: a dynamic auth provider that requests a token of `crm-tools` with the scope `crm-api` from `https://keycloak:8443`, trusting the authority from the directory `public` of the volume `credentials` (mounted read-only beside Caddy's), and refreshes it before it expires. The secret reaches the container by name (`-e KEYCLOAK_TOOLS_CLIENT_SECRET`), never on a command line. Before it fuzzes, the target requests a token the same way and requires `GET /api/v1/leads` to answer 200 with it, so a misconfigured realm cannot make every answer a documented 401 and the run pass. Schemathesis's check `ignored_auth`, part of "all checks", then proves that the API refuses requests without valid credentials. The hook's API is confirmed against Schemathesis 4.35.3 when implemented.

### `make prod-check`

It copies `OIDC_ISSUER`, `OIDC_AUDIENCE`, `OIDC_DISCOVERY_URL` and `OIDC_CA_FILE` from the `php` container with the other settings. After `/health` answers 200 with every check `ok` (now including the identity provider), it requires `GET /api/v1/leads` to answer 401 with `application/problem+json` and `WWW-Authenticate: Bearer` without a token, and 200 with a token from `crm-tools` passed to `curl` through its configuration on standard input. The production image thereby proves the real discovery, the real keys and the real validation. It needs the stack up and the development database migrated, which CI does before it.

### Health

`/health` gets a fifth check, `identity_provider`, last in the order, **optional**: `IdentityProviderHealthCheck` in `Shared\Infrastructure\Health` reads the discovery document at `OIDC_DISCOVERY_URL` with an HTTP client of its own (`OIDC_CA_FILE`, one second), and passes when it answers 200 with `issuer` equal to `OIDC_ISSUER`, so the classic mismatch between the provider's hostname and the API's setting shows on `/health`. It is optional because the keys are cached for ten minutes: an outage of the provider does not stop requests at once, and taking the API out of rotation would not bring the provider back.

### Configuration

| Variable | Development value | Used for |
| --- | --- | --- |
| `OIDC_ISSUER` | `https://localhost:${KEYCLOAK_PORT:-8443}/realms/crm` | The only accepted `iss`; the health check compares it with the discovery document |
| `OIDC_AUDIENCE` | `crm-api` | The required member of `aud` |
| `OIDC_DISCOVERY_URL` | `https://keycloak:8443/realms/crm/` | Base of discovery, with the trailing slash |
| `OIDC_CA_FILE` | `/run/credentials/tls/ca.crt` | The authority the provider's certificate is verified against |

They are part of the common environment of the application's containers in `compose.yaml`; `.env` has the same values, none of which is secret. The production image needs all four ([ADR 0032](0032-production-image-configured-only-by-its-environment.md)). The API holds no client secret: it never requests a token.

### Observability

The HTTP server span gets the attribute `user.id`, the token's subject, set, with the constant of the incubating semantic-conventions namespace (`UserIncubatingAttributes::USER_ID`, which the stable package lacks), by `RequestTracingSubscriber` when the response is sent and the request was authenticated. Log records get no user identifier: they carry `trace_id`, which leads to the span. The firewall logs a successful authentication with the token in the context, whose text names the subject; the Monolog processor `App\Delivery\Api\Security\AuthenticatedTokenRedaction`, bound to the `security` channel, replaces that token by its class before any handler sees the record. The subject is a pseudonymous identifier; no name, email or token is ever recorded. The `Authorization` header is never written anywhere: Symfony logs no headers, spans carry none, and Caddy redacts `Authorization` in its access log unless `log_credentials` is set, which the Caddyfile does not do.

## Consequences

- Every route under `/api/v1/` needs a token; the description says so, and the tests, the fuzzer and `prod-check` prove it.
- The API never calls the provider per request. It depends on the provider only for discovery and keys, at most once every ten minutes per Redis; a provider outage is felt after the cache expires, and is visible as `degraded` on `/health` at once. It is felt as refusal: with the keys expired and the provider unreachable, the handler cannot verify any token and answers every request `401` with `error="invalid_token"`, the answer of a bad token, so a client may discard a good one. A `503` would need a handler of our own around Symfony's; the outage is short-lived in the stack and visible on `/health`, so the API keeps Symfony's answer.
- Redis gets its first user, in the path of every authenticated request. A Redis outage costs each such request Redis's bounds plus two requests to the provider.
- The stack grows by one JVM service of several hundred megabytes, and the first `make up` builds its image. CI starts it with the rest.
- The database gains a role and a database; an existing `database_data` is removed once.
- A representative's identifier is the provider's, of whatever UUID version it uses; an aggregate's identifier stays a UUID v7. `ownerId` in the API is therefore a UUID, and every other identifier a UUID v7.
- A token is valid until it expires, at most five minutes, even after its client or user is disabled.
- Changing `KEYCLOAK_TOOLS_CLIENT_SECRET` needs `make keycloak-import`; changing `KEYCLOAK_ADMIN_PASSWORD` after the first start changes nothing, because the administrator exists in the database, as PostgreSQL keeps its passwords ([ADR 0033](0033-credentials-and-tls-for-the-backing-services.md)).
- The test suites need Keycloak up, like the other services of the stack: the test double serves the realm's real keys beside the test key. Only one channel test asks Keycloak for a token; the others sign their own, so their outcome does not depend on Keycloak's clock or token lifetime.
- An unauthenticated client learns which routes exist (404 and 405 come before 401).

## Alternatives considered

- **A static key set in the configuration (`keyset`) instead of discovery.** No network at run time, but every rotation is a deployment, and the realm's keys are made by Keycloak, not by `make credentials`. Rejected.
- **Token introspection (RFC 7662) or the `oidc_user_info` handler.** A disabled user is refused at once, but every request waits for the provider, which becomes required for every use case. Rejected for the user's decision of offline validation.
- **LexikJWTAuthenticationBundle or a custom authenticator.** The first issues its own tokens and is not a resource server of an external provider; the second rewrites what the security component already verifies. Rejected.
- **RS256, Keycloak's default.** Universally supported, but larger keys and signatures; the stack already chose ECDSA P-256 in ADR 0033 and every part here supports ES256.
- **Accepting several algorithms.** Nothing in the realm signs with another; each extra algorithm is surface. Rejected.
- **A fixed frontend URL inside the network (`https://keycloak:8443`) with `KC_HOSTNAME_ADMIN` for the console.** Works for tokens from inside the network, but a browser cannot reach the issuer, so the account pages and any future interactive login break. Kept as the fallback if the installed Keycloak does not separate the backchannel as documented.
- **A host entry for `keycloak` on the developer's machine, or Caddy proxying Keycloak under `https://localhost/auth`.** The first edits the host; the second couples the API's server to the provider and does not exist in a deployment. Rejected.
- **The key cache on the local filesystem.** No Redis in the request path, but each replica keeps its own copy and an emergency revocation has to reach every one. Rejected for Redis, whose outage only degrades.
- **Keycloak in development mode (`start-dev`).** Plain HTTP and an embedded database; contradicts ADR 0033. Rejected.
- **Keycloak's embedded database (`dev-file`) on a named volume.** No change to PostgreSQL and no recreated `database_data`, but not supported for production and outside the TLS and least-privilege model. Rejected by the user.
- **Keycloak without persistence, the realm imported fresh at every start.** The repository would always be the truth, but every restart makes new signing keys, and the API, holding the old ones for ten minutes, would refuse every new token meanwhile. Rejected by the user.
- **The OpenAPI description behind the token too.** Hides the surface, but a client needs the contract before it has a token, and the Swagger UI could not load it. Rejected by the user.
- **`SalesRepId` kept to UUID v7, with the realm's users seeded under v7 identifiers.** No change to ADR 0019, but a user created in Keycloak, with a v4 identifier, could never use the API, and a deployment's provider would have to issue v7 subjects. Rejected by the user.
- **The subject as an opaque string.** The most provider-agnostic, as OIDC defines `sub`, but every owner column is `uuid`, and the contracts and the event carry a UUID. Rejected by the user.
- **The owner of `assign` defaulting to the caller, or the acting representative recorded on every change.** The first is a new convenience, the second an audit trail through the domain and its events; both are scope the product does not ask for. Rejected by the user.
- **Locally signed tokens only, the real path proven by `prod-check` and `api-fuzz` alone.** A simpler double that serves only the test key, but no PHPUnit test would prove that a token of the real provider passes. Rejected by the user.
- **Demo representatives with a browser login (authorization code with PKCE) in the Swagger UI.** The fuller OIDC flow, but it needs human users and the Swagger UI's OAuth support, beyond this part. Rejected by the user.
- **A role in the token checked by the firewall, answered with 403.** The product has one role, and roles are out of scope; the audience already limits tokens to those minted for the API. Rejected.
- **The resource owner password grant for a demo user.** Simple from a command line, but RFC 9700 forbids it, and it would put a user's password through the tools. Rejected.
- **Real tokens in every channel test.** No double at all, but the channel tests fix the clock in the past, so every real token would be issued in the future; only invalid-signature cases could be crafted. Kept for one test with the real clock.
- **Tokens obtained by the Makefile and given to Schemathesis with `--header`.** Simpler, but the token would be on a command line and would expire during a long run, after which every answer is a documented 401. Rejected for the hook.
- **No health check of the provider.** One fewer probe, but the issuer mismatch, the commonest failure of this setup, would show only as 401s. Rejected.
