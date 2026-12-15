# Quality standards

## Quality gate

A change is complete when `make qa` passes. CI also runs mutation testing, the fuzzing of the `Api` channel and a dependency audit.

| Tool | Standard |
| --- | --- |
| ECS | Run on its PHP engine (`--no-blink`) from `ecs.php` ([ADR 0024](adr/0024-ecs-runs-the-coding-standard.md)). The PHP-CS-Fixer rules: the `@PER-CS` and `@Symfony` rule sets, the PHP and PHPUnit migration sets for the versions required in `composer.json`, `<?php declare(strict_types=1);` on the opening line, ordered imports, global classes imported with `use` while native functions and constants keep their leading backslash, test methods in snake case, no generated comments in migrations. Slevomat's `RequireAbstractOrFinal`: every class is `final` unless it is abstract. The project's `NoCommentSniff` (`tools/CodingStandard/`): no comments, and doc comments that declare types only ([ADR 0023](adr/0023-code-explains-itself-without-comments.md)) |
| Rector | No pending changes for the PHP sets of the required PHP version, the upgrade sets of the installed Symfony, PHPUnit and Doctrine versions, and Symfony code quality |
| PHPStan | Level max with strict rules and the Symfony, Doctrine and PHPUnit extensions; no baseline. The project's rules in `tools/PHPStan/`: `ContractsCarryOnlyScalarsRule` (C2) and `InnerLayerClassesAreReadonlyRule` (the `readonly` part of D2) ([ADR 0035](adr/0035-phpstan-rules-for-contracts-and-readonly-classes.md)) |
| Deptrac | Layer and module rules from the architecture document, encoded in `deptrac.php` for every module found in `src/`; zero violations |
| PHPUnit | All suites green; no skipped, incomplete or risky tests, no warnings or notices, and no deprecations that project code triggers or calls into (deprecations raised between two vendor packages are not reported) |
| Infection | Minimum 85% mutation score on `Domain` and `Application`, measured with the unit suite and counting code no test covers, reached by every module and by the shared kernel on its own |
| Composer audit | No known vulnerabilities |

Suppressions (`@phpstan-ignore`, baseline entries, Deptrac skips) are not used to get a change through. If a rule is wrong for the project, change the rule in its own commit and explain why.

An empty test suite and a mutation run without mutations both fail the gate: every suite has tests, and every module and `Shared` have logic in `Domain` or `Application` to mutate. A future module with nothing to mutate there, only interfaces or a read model, would fail the gate by design and needs the rule revisited first.

The mutation score is measured for each top-level directory of `src/` that has a `Domain` or an `Application`, every module and `Shared`, in a run of its own: one score over all of them would let a well-tested module carry one that is not. `make infection` finds the units from the directories, so a new module is measured without a change to the target, and a unit without a single mutation fails as the whole run did. Every unit runs even when one fails, and the target names the units below the threshold at the end.

## Coding rules

- Code is written for the newest stable PHP and Symfony and uses their current features where they make it clearer, for example property hooks, asymmetric visibility, `new` without wrapping parentheses and the pipe operator, instead of the older idiom. Rector and ECS rewrite what can be detected mechanically; the rest is a review point.
- Every PHP file starts with `<?php declare(strict_types=1);` on one line. Only the generated `config/bundles.php` and `config/reference.php` are exempt.
- A class of the global namespace (`DateTimeImmutable`, `Override`, `Throwable`) is imported with `use` like any other; a native function or constant keeps its leading backslash (`\sprintf`, `\JSON_THROW_ON_ERROR`), which lets OPcache resolve it at compile time. ECS applies both.
- Asymmetric visibility keeps the read visibility explicit, `public private(set)`, as PER-CS requires for every property; ECS restores an omitted `public`.
- Every class is `final` unless it is abstract, which ECS checks; value objects, commands, queries, events and DTOs are `final readonly`, which review checks.
- Constructor promotion, typed properties, and enums instead of constants for closed sets.
- No setters on aggregates. Named constructors (`Lead::capture(...)`) instead of public constructors for aggregates and for value objects with more than one way to be built.
- No `null` where a missing value has business meaning that deserves a name; no arrays as data structures across a class boundary, use typed objects or generics-annotated collections.
- Exceptions are specific classes with named constructors (`LeadCannotBeConverted::becauseNotQualified($status)`).
- No static service access, no service locator, no `DateTimeImmutable('now')` outside the `Clock` implementation. One exception: the OpenTelemetry API keeps the active span in static context, and `Shared\Infrastructure\Telemetry` may read it. No other namespace may name the OpenTelemetry API or SDK, which Deptrac checks ([ADR 0016](adr/0016-observability-with-opentelemetry.md)).
- Code explains itself, without comments ([ADR 0023](adr/0023-code-explains-itself-without-comments.md)). PHP code in `src/`, `tests/` and `tools/` has no `//`, `#` or `/* */` comment. A doc comment declares types only: `@param`, `@return`, `@var`, `@throws`, `@template`, `@template-covariant`, `@template-contravariant`, `@extends`, `@implements`, `@use`, and `@phpstan-*` except `@phpstan-ignore*`; no summary, no description, no prose after a tag's type or variable. Meaning goes into names: classes, methods, constants, explaining variables, named arguments, test names, assertion messages. A "why" that no name can carry goes into `docs/` or an ADR. Configuration keeps short comments on why: YAML, the Makefile, the Dockerfiles, and the PHP of `bin/`, `config/`, `public/`, `deptrac.php`, `ecs.php` and `rector.php`, which the sniff skips. Public API of the domain is documented by its tests.
- One command, one handler, one use case. Handlers are invokable.

## Testing strategy

| Suite | Scope | Uses | Speed |
| --- | --- | --- | --- |
| Unit | `Domain` and `Application` | Plain PHPUnit, in-memory repositories, fixed clock; no kernel, no database | Milliseconds |
| Integration | `Infrastructure` adapters | Kernel, real PostgreSQL and the real backing services; a test that writes to the database runs in a rolled-back transaction | Fast |
| Functional | A module against its contract; a channel over HTTP | Kernel, real database with the real outbox; the asynchronous leg run in-process, on demand; the kernel browser only for channel tests | Slower |

Each suite mirrors the structure of `src/`: `tests/Unit/Leads/Domain`, `tests/Integration/Leads/Infrastructure`, `tests/Functional/Leads` for the module's contract, `tests/Functional/Delivery/Api` for the channel. The shared kernel is tested the same way, under `tests/Unit/Shared`, `tests/Integration/Shared` and `tests/Functional/Shared`, and the project's coding-standard sniff under `tests/Unit/Tools`.

A test that writes to the database opens a transaction on the application's connection before it runs and rolls it back afterwards, through a trait in `tests/Support/`; a test of the asynchronous leg is the exception, as described under [Messaging in tests](#messaging-in-tests). Whatever the code under test does inside is a savepoint of that transaction. What a test puts on the broker, into the cache or into Elasticsearch is not rolled back: such a test cleans up the queue, the keys or the index it used.

A test that uses the deals index deletes the test indexes of the alias `crm_test_sales_deals` and runs the setup before it starts, through a helper in `tests/Support/Sales/`. Deleting the documents is not enough: Elasticsearch remembers the version of a deleted document for a minute (`index.gc_deletes`), so a test that writes a deal under the same identifier and a lower version would have its write refused. A test that reads what it wrote refreshes the index first, through the same helper; the code under test never asks for a refresh.

What each suite is responsible for:

- **Unit, Domain:** every invariant and every transition in the domain model document has a test for the allowed path and for each rejected path, asserting on recorded events and thrown exceptions. No kernel and no mocks.
- **Unit, Application:** handlers tested with in-memory repositories: the right aggregate is loaded, changed and saved; not-found cases; idempotency of integration event consumers. A projector is tested with in-memory implementations of its ports: it writes the current state, does nothing for a missing aggregate, and leaves the same state when it handles the same message twice. The handler that requests a projection publishes one private message per domain event, and a test asserts that every domain event of the module implements the interface that handler listens to (`DealEventsTest`).
- **Unit, shared kernel:** the aggregate base class records and releases events in order and only once; a failure refuses a malformed code; the failures the buses raise carry their code and their violations; each value object accepts, normalises and rejects what the domain model says.
- **Integration:** repositories round-trip aggregates including all value objects; read models return correct DTOs, filters and pagination; the unique index and optimistic locking behave as designed; an ACL adapter translates the other module's DTOs correctly, against a stub of its facade. A list served by a projection and its PostgreSQL fallback are run through one contract test with the same cases (`DealListContract`), as repositories are. The adapter of a search index is tested against the real Elasticsearch: the setup is idempotent, creates nothing for a write, and fills an index it creates (and deletes it when the fill fails); an older version never overwrites a newer one and an equal one is a success; a missing alias and an unreachable cluster are recoverable failures, and the client works again once the cluster is back; the strict mapping refuses an unknown field; a rebuild moves the alias, deletes the old index, brings in a change made while it filled the new one, refuses to start over an unfinished rebuild, and deletes the new index when the mapping is not the code's version. How a failed answer is classified (5xx, 429 and an unreachable cluster are recoverable, any other refusal is not) is tested against a PSR-18 stub, without a cluster. The same version rules are a contract test that the in-memory index of the unit tests passes too.
- **Integration, shared kernel:** the buses and every guard of their middleware, through the container and with fixtures; the atomicity of the outbox; the relay, the wire format and the trace across the asynchronous path; each health check against a service that answers and one that does not; the clock in UTC; the cache pool and the Elasticsearch client against their services, and `shared:search:setup` with a fixture index, whose outcome (state and documents written) the command prints; telemetry that is off. Credentials and TLS are proven, not assumed ([ADR 0033](adr/0033-credentials-and-tls-for-the-backing-services.md)): each of the five backing services refuses a plain-text connection, a client that trusts another authority (one the test generates) and a client that reaches it under a name its certificate does not carry (its IP address); and the settings of the test environment ask for verification. Keycloak is proven as the API relies on it ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)): its discovery document names `OIDC_ISSUER` as `issuer` when it is read at `OIDC_DISCOVERY_URL`; its keys are ES256; a token of `crm-tools` carries `crm-api` in `aud` when it was requested with that scope and not otherwise; and the health check of the identity provider passes against it and fails against a server that does not answer.
- **Functional, module:** every use case a module exposes in `Contracts` is exercised by dispatching its command or query on the bus, without HTTP: the happy path, the main failure, and the integration events and private messages it publishes. This is where a module's behaviour is proven. A query served by a projection is tested after the projection was fed in-process: the test hands the private message to the event bus as if it had been received from the module's queue, which is the consumer-test technique below, and refreshes the index. One test proves the list reads the projection: a change shows in the list only after it was projected.
- **Functional, channel:** thin. One happy path and the main error path per endpoint, asserting on routing, status code, headers, body shape and problem details, not on business rules; plus the end-to-end conversion flow from lead to customer and deal. That test takes a lead from capture to conversion over HTTP, runs the relay and the consumers of `Customers` and `Sales` in-process, and then follows the two links of the `202` answer: both answer `200`, with a customer and a deal under the identifiers the conversion returned, made from that lead and naming it. It then runs the relay and the consumer of `Sales` once more, for the private message of the opening, and finds the deal in `GET /api/v1/deals` filtered by the customer. It proves that one request reaches both modules and the deals list through the whole asynchronous path and that the API's promise of the two links holds. Every exchange is validated against the OpenAPI description the channel serves at `/api/doc.json` ([ADR 0025](adr/0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md)): `ApiTestCase` in `tests/Support/` keeps the kernel between requests (the browser would otherwise reboot it before each one, dropping the connection and the rolled-back transaction) and checks every response of a route under `/api/v1/`, and every request that succeeded, with osteel/openapi-httpfoundation-testing. A test fails when a route under `/api/v1/` is not described.

**Authentication in channel tests** ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)). `ApiTestCase` sends a valid token with every request unless the test asks for none, so a test of an endpoint is about the endpoint. The tokens are signed by the tests: `TestTokens` in `tests/Support/Security/` creates an ES256 key once per process, in memory, and signs tokens with the claims a test chooses, around the clock the test fixed. In the `test` environment the framework's HTTP client, which only the OIDC discovery uses, is the fixture `TestIdentityProvider` (`config/services_test.yaml`): it answers the discovery document with `OIDC_ISSUER` as `issuer`, and a key set made of the realm's real keys, fetched from Keycloak through a client of its own, and the test key. Everything after the transport is the production code: the handler, its claim checks, the key cache and the channel's provider and challenge. The authentication tests cover:

- a valid token: the request passes (that its subject becomes `user.id` on the server span is tested with the other request spans, in the integration suite of the shared kernel);
- no token, and another scheme than `Bearer`: 401 with `WWW-Authenticate: Bearer realm="crm-api"`;
- a malformed token, one signed by an unknown key, with `alg` `none` or HS256, expired, not yet valid, of another issuer, of another audience, and one whose `sub` is not a `SalesRepId`: 401 with `error="invalid_token"`; each answer a problem details document that says nothing of the reason;
- every route under `/api/v1/`, listed from the router, answers 401 without a token; `/health` and `/api/doc.json` answer without one; the description declares `bearerAuth`, the top-level `security` and a 401 with `WWW-Authenticate` on every operation;
- the real path, once: with the real clock restored (`self::mockTime(false)`), a token that Keycloak issues to `crm-tools` with the scope `crm-api` is accepted, and one issued without the scope is refused. The client's secret reaches PHPUnit through `make test`.

### Fuzzing the channel

`make api-fuzz` runs Schemathesis, in its Docker image, against the running stack, over HTTPS verified against Caddy's local root, which it reads from the volume `caddy_data` ([ADR 0033](adr/0033-credentials-and-tls-for-the-backing-services.md)). It authenticates as `crm-tools` through a hook that requests and renews real tokens from Keycloak, and refuses to start unless such a token is accepted, so that a broken realm cannot pass as a run of documented 401s; its check `ignored_auth` proves that every operation refuses a request without valid credentials ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)). It generates requests from the OpenAPI description and runs all of its checks on the answers except `positive_data_acceptance`: a schema cannot state every rule on values (an active ISO 4217 currency, no control characters, a name that is blank after trimming, the HTML5 rule for an address), and the API answers those with a documented 422. It writes to the development database. It is not part of `make qa`: CI migrates the development database and runs it after the quality gate.

### Fixtures for the shared kernel

The buses, the outbox and the relay are tested before and apart from any module, with fixtures in `tests/Fixture/` (`App\Tests\Fixture`): commands, queries and their handlers, an aggregate that records domain events, a handler that turns one into an integration event, and a consumer of that event. They are services of the `test` environment, registered in `config/services_test.yaml` and `config/packages/test/` ([ADR 0017](adr/0017-test-only-wiring-in-the-application-configuration.md)), and they join the buses through the marker interfaces exactly as a module's handlers do.

- A fixture consumer hears the transport `tests`, and a fixture integration event has a name that starts with `tests.`, by the same conventions that apply to a module.
- A test reaches a fixture through the buses, never by fetching it from the container: PHPStan reads the container of the `dev` environment, where the fixtures do not exist.
- The fixture aggregate is mapped by attributes, in `config/packages/test/doctrine.yaml`, and each test creates its table: inside its rolled-back transaction, or, for a test of the asynchronous leg, committed and dropped again by the test. No migration and no file under `src/` knows it.
- A fixture `SearchIndexSetup` stands in for a module's search index in the test of `shared:search:setup`, under an alias of its own that starts with `crm_test_tests_`; the test deletes its index again.
- The fixture `TestIdentityProvider` replaces the framework's `http_client` in the `test` environment, which only the OIDC discovery uses; see the channel's [authentication tests](#testing-strategy). The health check of the identity provider builds its own client and so still reaches the real Keycloak.

### Messaging in tests

Nothing about messaging is replaced in the `test` environment. The outbox is the real table in `app_test`, and the broker is the real one in the virtual host `app_test`. What differs is that no worker runs.

- A test of a use case stops at the outbox. It asserts on the rows the use case stored: the name, the body and the headers of each event.
- A test of a consumer hands the event to the event bus as if it had been received from the module's queue (an envelope with a `ReceivedStamp` of the module's transport). Nothing leaves the process.
- A test of the asynchronous leg runs the relay and a consumer in-process (`messenger:consume` with a message and a time limit), each for a bounded number of messages, against the real broker. These are the tests of the shared kernel, the consumer tests of each module, the test that a change of a deal reaches the index (`DealProjectionReachesTheIndexTest`) and the end-to-end conversion flow. Such a test commits to `app_test`, so it starts and ends by emptying `shared.outbox` and `shared.failed_message`, dropping its fixture tables and purging its queue (`MessagingTestCase`); one that uses the deals index also recreates it. The channel test of the conversion extends `CommittingApiTestCase` instead of `ApiTestCase`: it does not roll back, and it starts and ends by emptying the tables of `Leads`, `Customers` and `Sales`, the outbox and `shared.failed_message`, by purging `crm.customers` and `crm.sales`, and by recreating the deals index.
- A test of a recoverable failure overrides `ELASTICSEARCH_URL` to a port nothing listens on, lets the consumer fail, and asserts that the message is waiting for its retry and is not in `shared.failed_message`.
- An in-memory transport is not used for the outbox: it would keep the event of a command that rolled back.

Rules:

- Tests are named after behaviour: `test_a_lead_without_owner_cannot_be_marked_contacted`.
- Test data is built with builders or object mothers (`LeadMother::qualified()`), not with fixtures files or repeated constructor calls.
- Mocks are used only for ports at the edge of the system. Domain objects are never mocked.
- In-memory repository implementations live in `tests/` and are verified against the same contract test as the Doctrine implementations.
- A bug fix starts with a failing test.

## Git

- Conventional Commits (`feat(leads): qualify a lead`), written in English, one logical change per commit.
- `master` is always green. Work happens on short-lived branches and is merged through pull requests.

## Architecture rules without automatic enforcement

The [architecture document](03-architecture.md#enforcement) lists what the tools check and which rules are left to review. Of the reviewed rules, these could be checked by a tool and are not yet. Each is closed when the code it needs exists; none is a reason to relax the rule in the meantime.

| Rule | What would enforce it | Waits for |
| --- | --- | --- |
| B2, joins | Review. A database role per module that can read only its own schema would enforce it, at a cost out of proportion here | A decision by the user |
| Q1, state outside PostgreSQL | Review. The read-only transaction on `query.bus` covers PostgreSQL; a query that writes to the cache or to a search index is not stopped by it. The deals list reads Elasticsearch through a client that could write | |
| Q3, a change that records no event | Review. The command pipeline stops a second aggregate that records an event and a command inside a command; an aggregate changed silently is not seen | |
| A backing-service client that is installed and not fenced | Review of every change that adds a package or an extension: a new client of a backing service is added to the fence in the same change. Deptrac checks the list it is given, not that the list is complete | |
| Every other rule under "Review" | Review only: these are judgments about meaning and design, not about structure | |

Closed by the buses ([ADR 0011](adr/0011-middleware-that-enforces-the-write-and-read-rules.md)): Q1 for PostgreSQL, Q3 for aggregates that record events, D6, and I3, which has both a guard on the event bus and an integration test that makes a command fail and finds the outbox empty.

Closed with the first module and the first channel, by `ModulePersistenceTest` and `ModuleConfigurationTest`: B2 for foreign keys and for ORM relations; B3 and B4, as far as a mapping or a migration names the schema; a controller in a directory without a `config/routes.yaml`.

Closed with the first consuming module, by `ConversionReachesCustomersTest`, and repeated for the second, by `ConversionReachesSalesTest`: I6 for bindings. Each test converts a lead and runs the relay and the consumer of its module in-process against the real broker, so the customer or the deal appears only if the queue (`crm.customers` or `crm.sales`) is bound to the event's name and its handler runs. A future consumer needs such a test of its own.

Closed with the first publishing module, by `ContractEventNamesTest`: I7 for names. It globs `src/*/Contracts/Event/*.php` and asserts that each class has a registered name. A new event's name must be the one its class name implies (`LeadConvertedV1` of `Leads` is `leads.lead_converted.v1`) and must then be added to the test's list of names published so far. Every name on that list must stay registered, so a class may be renamed or moved but its name never changes or disappears. A module's event is covered without a test of its own. With the first module-private message the test also asserts that every registered name is on the list, so a private name (I8) is as permanent as a public one; the cache warmup refuses a transport that binds another module's private name.

Closed with the deals projection: Q7 for `Sales` in part. `DealEventsTest` fails when a domain event of `Sales` does not implement `DealEvent`, which would leave its changes out of the index; `DealListContract` runs every case of the list against the Elasticsearch and the PostgreSQL read model, so the fallback and the projection cannot drift apart; `DealProjectionReachesTheIndexTest` proves the binding of `sales.deal_projection_due.v1` to `crm.sales`.

Closed by ECS ([ADR 0024](adr/0024-ecs-runs-the-coding-standard.md)): the `final` part of D2, by Slevomat's `RequireAbstractOrFinal`.

Closed by the project's PHPStan rules ([ADR 0035](adr/0035-phpstan-rules-for-contracts-and-readonly-classes.md)): C2, by `ContractsCarryOnlyScalarsRule`, which accepts in a module's `Contracts` only `final readonly` classes whose properties are scalars or lists of scalars or of the module's own `Contracts` DTOs, interfaces whose methods take and return only such types, and no enum; and the `readonly` part of D2, by `InnerLayerClassesAreReadonlyRule`, which requires `readonly` on every class in `Domain`, `Application` and `Contracts`, of the modules and of `Shared`, and in a channel's `Request` and `Response`, except an aggregate and an exception. The rules recognise a class by its namespace: a class outside those namespaces is not checked.

Closed by Deptrac ([ADR 0018](adr/0018-only-infrastructure-names-backing-service-clients.md)): the clients of the backing services, Doctrine, PDO, the Elasticsearch client, `ext-redis`, `ext-amqp` and Messenger, can be named only by a module's `Infrastructure` outside `Acl/` and by `Shared\Infrastructure`. The same check keeps the OpenTelemetry API inside `Shared\Infrastructure\Telemetry`.

## Definition of done

1. Behaviour matches the docs, or the docs were updated in the same change.
2. Tests exist at the levels listed above for the change.
3. `make qa` passes and the mutation score did not drop below the threshold.
4. The change was reviewed by the `code-reviewer` agent or a human, and findings were resolved.
5. The task ends with feedback to the user, as described under "Working mode" in `CLAUDE.md`.
