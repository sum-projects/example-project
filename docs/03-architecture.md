# Architecture

This document is the source of truth for the architecture rules. `CLAUDE.md` and `.claude/rules/` carry short digests of it and point back here.

## How to read the rules

Every rule has an identifier (`L1`, `C2`) and a status. The letters stand for layers and modules (L), boundaries (B), contracts (C), domain (D), queries and commands (Q), entry points (E) and integration between modules (I); `M1` to `M6`, and `M1b`, are the roadmap's milestones, not rules.

- **Invariant.** Deviating from it needs the user's approval before the change is made.
- **Default.** A different solution may be chosen when it is better in the situation at hand. Every deviation is reported with its reasoning and recorded as an ADR.

A rule that does not hold up in practice is changed here, through a question to the user and an ADR. It is never worked around silently.

## Style

A modular monolith: one deployable Symfony application, divided into modules that match the bounded contexts, plus a delivery layer for the channels that clients talk to and a minimal shared kernel. Each module is layered hexagonally and applies CQRS. See [ADR 0001](adr/0001-modular-monolith-with-hexagonal-layers.md), [ADR 0006](adr/0006-delivery-layer-for-client-facing-channels.md) and [ADR 0007](adr/0007-contracts-as-the-public-api-of-a-module.md).

## Directory layout

```
src/
  Leads/                     a module; every module has the same structure
    Contracts/               the module's only public API
      Command/               commands exposed to the delivery layer
      Query/                 queries exposed to the delivery layer, with their result DTOs
      LeadsApi.php           facade: narrow synchronous API for other modules
      Dto/                   DTOs of the facade
      Event/                 integration events, versioned
    Domain/                  aggregates, value objects, domain events, exceptions, repository ports
    Application/
      Command/ Query/        private commands and queries, and the handlers of all of them
      EventHandler/          reactions to domain events, to other modules' integration events and to the module's private messages
      Projection/            optional: the private message, the document and the ports of a projection (Q7, I8)
    Infrastructure/
      Persistence/           Doctrine repositories, Migrations/, Type/ (custom DBAL types), the failures of unique indexes
      ReadModel/             DBAL implementations of the read ports
      Search/                optional: Elasticsearch implementations of a projection's ports and of the read port it serves
      Messaging/             the names of the integration events and private messages the module publishes
      Acl/                   adapters to other modules' facades
    UserInterface/           optional: Http/, Cli/ for the module's technical adapters only
    config/                  the module's services, routing and slice of bundle configuration
  Delivery/                  entry points of the client-facing channels
    Api/ Admin/ Cli/         one directory per channel, created with its first entry point
      <Resource>/            Controller/, Request/, Response/ of one resource, such as Leads/
      ProblemDetails/        the channel's error format: Problem, ProblemFactory, ProblemDetailsListener
      Resource/              what every resource shares: ResourceId and its value resolver, CreatedResourceResponse, MoneyRequest and MoneyResponse
      OpenApi/               the channel's OpenAPI attributes
      Security/              who may call the channel: the authenticated user, its provider, the 401 challenge
    config/
  Shared/                    shared kernel
    Domain/                  base domain classes and Failure/, the failure types (see the domain model)
    Application/             CommandBus, QueryBus, EventBus interfaces; handler markers; the UuidFactory port; Failure/, the failures the buses raise
    Infrastructure/
      Bus/                   Messenger bus adapters, middleware, handler wiring
      Messaging/             outbox relay, wire format and names of integration events
      Persistence/           Migrations/ for the tables of the shared schema, Type/ for the shared value objects
      Telemetry/             tracing and log correlation
      Health/ Elasticsearch/ Redis/   health checks, the search clients and the setup of every module's search index, the Redis connection
      Clock/ Uid/            the implementations of the Clock and UuidFactory ports
    UserInterface/           technical entry points that belong to no module: Http/ (health), Cli/ (broker topology, search indexes)
      Http/Response/         the JSON replies of every HTTP entry point and the listener that renders them
    config/
tests/
  Unit/ Integration/ Functional/     each mirrors the src/ structure
  Fixture/ Support/                  outside the suites: test-only messages and handlers; helpers shared by tests
config/ docker/
```

The namespace root is `App\`. `Shared` and `Delivery` are reserved names; every other directory in `src/` is a module. Directories are created when they get their first class, never ahead of it.

## Modules and layers

| Rule | Status | |
| --- | --- | --- |
| L1 | Invariant | A module is a bounded context and lives in `src/<Module>/`. Its boundary follows business language and processes, not entities or tables. |
| L2 | Invariant | Dependencies point inward, as set out in [Dependency rules](#dependency-rules). Never the other way round. |
| L3 | Invariant | `src/Shared/` is a minimal shared kernel: base domain classes, bus interfaces, technical adapters. It holds no business logic. |
| L4 | Default | A simple CRUD module does not need full DDD inside. Its boundary and its `Contracts` apply all the same. |

### Dependency rules

| Code in | May depend on | Must not contain |
| --- | --- | --- |
| `Contracts` | PHP itself; validation constraints as attributes on commands and queries | Domain types, behaviour |
| `Domain` | `Shared\Domain`, PHP itself, the column-mapping attributes of the ORM (D1, ADR 0036) | Framework or other ORM classes, other attributes, I/O |
| `Application` | own `Domain` and `Contracts`; `Shared\Domain`, `Shared\Application`; validation constraints | HTTP, SQL, Doctrine, Messenger, another module |
| `Application\EventHandler` | the same, and other modules' `Contracts\Event` | Another module's facade |
| `Infrastructure` | own `Domain`, `Application` and `Contracts`; `Shared\Domain`, `Shared\Application`, `Shared\Infrastructure`; vendor libraries, backing-service clients included | Business rules |
| `Infrastructure\Acl` | own `Domain` and `Application`; `Shared\Domain`, `Shared\Application`, `Shared\Infrastructure`; other modules' facade and its DTOs; vendor libraries except backing-service clients | Business rules, persistence |
| `UserInterface` | own `Application`, `Contracts\Command` and `Contracts\Query`; `Shared\Domain`, `Shared\Application`, `Shared\Infrastructure`; vendor libraries except backing-service clients | Business rules, Domain types, repository or ORM access |
| `Delivery` | every module's `Contracts\Command` and `Contracts\Query`; `Shared\Domain`, `Shared\Application`, `Shared\UserInterface\Http\Response`; vendor libraries except backing-service clients | Business rules, module internals, persistence |
| `Shared\Domain` | PHP itself | Business logic |
| `Shared\Application` | `Shared\Domain` | Business logic |
| `Shared\Infrastructure` | `Shared\Domain`, `Shared\Application`; vendor libraries, backing-service clients included | Business logic |
| `Shared\UserInterface` | `Shared\Domain`, `Shared\Application`, `Shared\Infrastructure`, `Shared\UserInterface\Http\Response`; vendor libraries except backing-service clients | Business logic |
| `Shared\UserInterface\Http\Response` | vendor libraries except backing-service clients | Business logic, knowledge of a channel or of an entry point |

PHP's built-in classes are available everywhere, with one exception: a class that a PHP extension provides as a client of a backing service is fenced like any other client. Validation constraints are the `Symfony\Component\Validator\Constraints` namespace, the only vendor code `Contracts` and `Application` may name ([ADR 0009](adr/0009-vendor-free-application-and-contracts.md)).

A backing-service client is a class through which code talks to a service that stores the application's state or carries its messages ([ADR 0018](adr/0018-only-infrastructure-names-backing-service-clients.md)):

| Service | Fenced |
| --- | --- |
| PostgreSQL | The `Doctrine\` namespace and Symfony's Doctrine bridge, `Symfony\Bridge\Doctrine\`; `PDO`, `PDOStatement`, `PDOException`, `PDORow`, the `Pdo\` namespace; Symfony's `PdoAdapter`, `DoctrineDbalAdapter` and `PdoSessionHandler` |
| Elasticsearch | The `Elastic\` namespace: the client and its transport; Monolog's and its Symfony bridge's handlers that write to Elasticsearch |
| Redis | The classes of `ext-redis` (`Redis`, `RedisArray`, `RedisCluster`, `RedisSentinel`, `RedisException`, `RedisClusterException`) and every class of a Symfony component whose name starts with `Redis`, such as the cache adapters; Monolog's Redis handlers; Symfony's cache `AbstractAdapter`, whose `createConnection()` hands out a client |
| RabbitMQ | The classes of `ext-amqp`: every class in the global namespace whose name starts with `AMQP`; Monolog's `AmqpHandler` |
| The buses and their transports | The `Symfony\Component\Messenger\` namespace as a whole |

Only a module's `Infrastructure` outside `Acl/` and `Shared\Infrastructure` may name one. Every other layer reaches a backing service through a port or an adapter: an entry point through a class in `Infrastructure`, the buses through the interfaces in `Shared\Application`. Abstractions that hide a client stay outside the fence: the PSR and Symfony cache contracts, the logger, an HTTP client. A package or extension that brings a new client is added to this list in the change that installs it.

`deptrac.php` encodes this table and fails the build when it is broken. It finds the modules by listing `src/`, so a new module gets the rules without a configuration change. It carves `Shared\UserInterface\Http\Response` out of `Shared\UserInterface` as a layer of its own, `SharedHttpResponse`, so that a channel may use the JSON replies without reaching the technical entry points ([ADR 0026](adr/0026-json-replies-through-the-shared-kernel.md)). A class under `App\` outside these layers fails the build as soon as it uses, or is used by, any other class of the project or a vendor class. It also keeps the OpenTelemetry API and SDK inside `Shared\Infrastructure\Telemetry`, which is a coding rule and not a layer rule ([ADR 0016](adr/0016-observability-with-opentelemetry.md)).

## Module boundaries

| Rule | Status | |
| --- | --- | --- |
| B1 | Invariant | A module uses another module only through its `Contracts`: the facade, through an adapter in `Infrastructure/Acl/`, and integration events, in handlers in `Application/EventHandler/`. |
| B2 | Invariant | No foreign keys, joins or ORM relations between modules. One module refers to another's data by identifier only. |
| B3 | Invariant | Each module owns its tables and its migrations. |
| B4 | Default | One database schema per module, one connection for the whole application ([ADR 0008](adr/0008-module-owned-schema-migrations-and-configuration.md)). |
| B5 | Invariant | Boundaries are checked by a tool in CI (Deptrac), not by convention alone. |

## Contracts

`Contracts` has three parts, each with its own audience:

| Part | Holds | Used by |
| --- | --- | --- |
| `Contracts/Command/`, `Contracts/Query/` | Use cases exposed outside the module, with the queries' result DTOs | The delivery layer, and the module itself |
| `Contracts/<Module>Api`, `Contracts/Dto/` | The facade interface and its DTOs: a narrow, synchronous API | Other modules, through an ACL adapter |
| `Contracts/Event/` | Integration events with a stable, versioned schema | Other modules' event handlers |

| Rule | Status | |
| --- | --- | --- |
| C1 | Invariant | Other modules use only the facade and the events. Outside the owning module, the commands and queries in `Contracts` are used by the delivery layer and by nothing else. |
| C2 | Invariant | No domain types in `Contracts`: only `readonly` DTOs made of scalars and identifiers. An identifier is carried as a string. |
| C3 | Default | A command or query is placed in `Contracts` only when an entry point outside the module uses it. Otherwise it stays in `Application/`. |
| C4 | Default | The two audiences get separate DTO families. A query's result lives next to the query; the facade's DTOs live in `Contracts/Dto/`; neither refers to the other. |

C4 lets the channel-facing and the module-facing contract change independently, and lets Deptrac enforce C1 exactly instead of approximately.

## Domain

| Rule | Status | |
| --- | --- | --- |
| D1 | Invariant | Zero dependencies on the framework, the ORM or infrastructure. One exception: the mapping attributes of the ORM, which map an aggregate and its embeddables on the class itself ([ADR 0036](adr/0036-doctrine-mapping-attributes-on-domain-classes.md)). |
| D2 | Default | `final` classes, `readonly` value objects, enums for closed sets, named constructors. State changes only through methods that express business intent; no setters. |
| D3 | Default | Small aggregates that enforce their invariants inside. One aggregate refers to another by identifier. |
| D4 | Default | The identifier is a value object, a UUID v7 generated before persistence ([ADR 0005](adr/0005-application-generated-uuid-v7.md)). |
| D5 | Default | Time comes from the `Clock` port of the shared kernel. Aggregates carry a version for optimistic locking. |
| D6 | Default | The aggregate records its domain events. They are published after the write, in the same transaction. |

The domain model, with every invariant and transition, is in [02-domain-model.md](02-domain-model.md).

## CQRS

Three Symfony Messenger buses, hidden behind the interfaces in `Shared\Application`. See [ADR 0002](adr/0002-cqrs-on-symfony-messenger.md), [ADR 0010](adr/0010-bus-contracts-and-shared-failure-types.md) and [ADR 0011](adr/0011-middleware-that-enforces-the-write-and-read-rules.md).

| Bus | Purpose | Middleware, in order | Handlers |
| --- | --- | --- | --- |
| `command.bus` | Change state | tracing, validation, transaction, domain event dispatch | Exactly one per command, returns `void` |
| `query.bus` | Read state | tracing, validation, read-only transaction | Exactly one per query, returns its result DTO |
| `event.bus` | Announce facts | tracing, outbox relay, check for an unhandled consumed event | Zero or more per event |

The middleware of each bus sits between Messenger's default middleware and the handler. Tracing is described in the [infrastructure document](05-infrastructure.md#observability), the relay under [Communication between modules](#communication-between-modules).

| Rule | Status | |
| --- | --- | --- |
| Q1 | Invariant | A query never changes state. |
| Q2 | Default | `Application` depends on the `CommandBus`, `QueryBus` and `EventBus` interfaces from `Shared`, not on Messenger. A handler joins its bus by implementing a marker interface, not by attribute ([ADR 0009](adr/0009-vendor-free-application-and-contracts.md)). |
| Q3 | Default | A command returns nothing. One command is one transaction and changes one aggregate. |
| Q4 | Default | A query handler reads through DBAL straight into a `readonly` DTO and bypasses the aggregates. |
| Q5 | Default | Writes and reads use the same database. A separate read model, a projection built from events, is introduced only for a concrete need. |
| Q6 | Default | Event sourcing is used only where the history of changes is a business requirement. It is decided per module, after asking the user. |
| Q7 | Default | A projection outside PostgreSQL is fed by a module-private message through the outbox (I8), written idempotently under the aggregate's version, never written by a query, and rebuilt from the module's own tables, which stay the source of truth ([ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md)). |

One deviation is in force: `Sales` reads its list of deals from an Elasticsearch projection, which departs from Q4 and Q5 ([ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md)). Every other query reads PostgreSQL through DBAL.

### Bus contracts

```php
namespace App\Shared\Application;

interface CommandBus
{
    public function dispatch(object $command): void;
}

interface QueryBus
{
    /**
     * @template TResult of object
     *
     * @param class-string<TResult> $resultType
     *
     * @return TResult
     */
    public function ask(object $query, string $resultType): object;
}

interface EventBus
{
    public function publish(object $event): void;
}
```

- A command, a query and an event are plain objects. They implement no shared interface, because `Contracts` may not name a type from `Shared`.
- The caller of `ask` names the class of the result: `$queryBus->ask(new GetLead($id), LeadView::class)`. The bus fails with a `LogicException` when the handler returned anything else. A query result is therefore always one `readonly` DTO, and a missing resource is a `NotFound` failure, never `null`.
- `publish` takes a domain event, or an integration event or module-private message whose name is registered. A domain event reaches its handlers synchronously. The other two are stored in the outbox. Anything else is rejected with a `LogicException`.
- `CommandHandler`, `QueryHandler` and `EventHandler` are empty marker interfaces. A handler is invokable and takes its message as its only argument. The container registers every service that implements a marker for that marker's bus when it is built; this is declared once, and a module's `config/` says nothing about buses.
- A bus rethrows the exception the handler threw, so the caller sees the failure itself and not Messenger's wrapper.

### Write side

1. The entry point builds an immutable command and dispatches it.
2. Validation checks the command against the constraints declared on it. A command that breaks one never reaches its handler: the bus throws `ValidationFailed` with every violation.
3. The transaction middleware opens a transaction on the application's connection.
4. The handler loads one aggregate through its repository port, calls one intention-revealing method, and saves it.
5. The domain event dispatch writes the pending changes, releases the events the aggregate recorded and publishes them on the event bus, in the order they were recorded. The aggregates are collected before the write, because a removed aggregate leaves the unit of work with it, and the step repeats until a pass finds no event; after ten passes the command fails, because a chain that does not end is a defect. Their handlers run now, inside the transaction; this is where a module turns a domain event into an integration event for the outbox. If more than one aggregate recorded events, the command fails (Q3).
6. The transaction middleware commits. Any exception on the way rolls everything back: the aggregate change, whatever the event handlers wrote, and the outbox row.

The unit of work is empty when the command is done, whether it succeeded or failed. A lost optimistic lock surfaces as `ConcurrentModification`.

A uniqueness rule is checked before the write and backed by a unique index, and two commands that run at the same time can both pass the check. A module therefore names the failure each of its unique indexes stands for, in a class in `Infrastructure/Persistence/` that implements `UniqueIndexFailures`. When the write breaks such an index, the command fails with that failure instead of a database error. An index nobody named stays an unexpected error ([ADR 0020](adr/0020-unique-index-violations-become-domain-failures.md)).

Before every write the pipeline checks that the transaction it opened is still there. It cannot ask whether a transaction is active: a closed connection reconnects at the next statement, and the ORM then opens and commits a transaction of its own around the flush, outside the command. The transaction is therefore identified by its nesting level and the native connection it was opened on. The nesting level is compared first, because asking for the native connection reconnects a closed one. A handler that commits and begins a new transaction on the same connection keeps both values and is not detected. When the connection was lost on the way, the command fails with `TransactionLost` instead of writing on a new connection without a transaction. The check covers what the ORM writes; a handler that catches the loss and then sends SQL through DBAL itself is not stopped, which is one more reason why a handler catches no infrastructure exception.

Handlers orchestrate; they do not decide. A conditional on aggregate state in a handler is a rule that belongs in the aggregate.

### Read side

`Application` defines the read port (for example `LeadReadModel`); `Infrastructure/ReadModel` implements it with SQL against the module's own tables and maps rows to immutable DTOs. A read served by a projection is implemented in `Infrastructure/Search` instead (see [Projections](#projections)). Lists are paginated: the result DTO carries the items together with `page`, `perPage` and `total`. A result exposed in `Contracts` declares that page shape itself, because `Contracts` may not name a type from `Shared`.

The query bus validates the query like a command and then runs its handler in a transaction that the database treats as read-only, so a query that writes to PostgreSQL fails there (Q1). A query of its own runs at the isolation level `REPEATABLE READ`, so that all its statements read one snapshot: the `total` of a list and its items agree. A query inside a command reads what the command sees: it runs in a savepoint, and read-only mode ends with it, so the command can write again. A query ends in a rollback, never a commit. When that rollback fails the connection is closed; the failure is only logged for a query of its own, and inside a command it fails the command with `TransactionLost`.

### Projections

A projection is a copy of a module's data in another store, shaped for one read (Q7). Today there is one: the list of deals in Elasticsearch ([ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md)).

- **Feeding.** Every domain event of the aggregate leads a handler to publish a private message that names the aggregate (I8). It is stored in the outbox with the change and reaches the module's queue through the relay. Its handler reloads the aggregate's current state from the module's tables through a port, the version included, and writes it to the projection. The message carries no state, so any message brings the projection up to date.
- **Ordering.** The projection keeps a version per document and accepts a write only with a higher one: the aggregate's optimistic-lock version, read in the same statement as its state. Repeated, late and racing writes therefore end with the newest state (I4). A write the projection refuses as not newer is a success.
- **Creation.** No write creates the store's structure. A console command sets it up, as `shared:messaging:setup` declares the broker topology; when the setup creates the projection it also fills it from the module's tables, and the module's own command rebuilds it from them.
- **Reading.** The query handler reads through the same read port as any other; its implementation in `Infrastructure` reads the projection. The query bus still runs it in a read-only PostgreSQL transaction, which does not guard the projection: that a query never writes there is a review point (Q1).
- **Freshness.** A projection lags behind the writes by the time the message needs through the outbox, the relay, the broker and the worker. The single resource stays on PostgreSQL and is always current.

### Dispatching from a handler

| Message | Dispatched from | Result |
| --- | --- | --- |
| Command | An entry point, or a handler of an integration event | Its own transaction |
| Command | Inside another command: its handler, or a handler of one of its domain events | Rejected with a `LogicException` |
| Query | Anywhere | Read-only; inside a command it sees that command's uncommitted writes |
| Domain event | The command pipeline, from the aggregate | Handlers run inside the command's transaction; a failing handler fails the command |
| Integration event | A handler of a domain event | Stored in the outbox, in the command's transaction |
| Module-private message | A handler of one of the module's own domain events | Stored in the outbox, in the command's transaction (I8) |
| Integration event or private message | Anywhere without an open transaction | Rejected with a `LogicException` (I3, I8) |

A change to a second aggregate is never made inside the first one's command, even within one module. It is a reaction to an event that travelled through the outbox, and so runs in a transaction of its own.

## Entry points

An entry point is where the outside world reaches a use case: an HTTP controller, a console command, a scheduler task, a webhook receiver. It has two possible homes. Both are valid, and each has situations where it is the better one. See [ADR 0006](adr/0006-delivery-layer-for-client-facing-channels.md).

**Variant A: the delivery layer, `src/Delivery/<Channel>/`.** Controllers, request DTOs, and response DTOs that map the contract DTOs to the channel's response; the channel's error format and its description for clients.

- Strengths: data from several modules can be composed; a channel's conventions (authorization, versioning, error format, OpenAPI) live in one place; modules are tested against their contract, without HTTP.
- Weaknesses: the commands and queries a channel uses become public; a feature needs changes in two places.

**Variant B: the module, `src/<Module>/UserInterface/`.** The entry point is part of the module, and its commands and queries stay private.

- Strengths: full encapsulation and autonomy; the whole feature in one place; the module is easy to extract together with its API.
- Weaknesses: no natural place for composition across modules; channel conventions scattered over the modules.

### Selection rule

| Rule | Status | |
| --- | --- | --- |
| E1 | Invariant | The home of an entry point is decided by the steps below, in order. |

1. It composes data or triggers use cases from more than one module: the delivery layer.
2. It belongs to a channel with its own contract towards a client (frontend API, admin API, partner API): `Delivery/<Channel>/`, even when it touches a single module.
3. It is a technical adapter of one module (a webhook from an external system that this module integrates with, a maintenance console command of the module, a scheduler task of the module): `<Module>/UserInterface/`.
4. It is a technical entry point that belongs to no module, such as the health endpoint: `Shared/UserInterface/`.
5. No clear fit: ask the user.

The REST API described in [04-api.md](04-api.md) is the `Api` channel, so all of its endpoints fall under step 2.

A module's `UserInterface` may not depend on its own `Infrastructure` (the table in "Dependency rules"), so a maintenance command of a module reaches an adapter only through a port in its `Application`: `sales:deals:reindex` in `Sales/UserInterface/Cli` calls the ports `DealSearchIndex` and `DealDocuments`, whose Elasticsearch and DBAL implementations the container injects.

Moving the whole project to variant B makes sense when modules get separate teams, when endpoints rarely cross module boundaries, or when a module is to be extracted into its own service together with its API. That is a project-level decision, made together with the user and recorded as an ADR.

### Rules of the delivery layer

| Rule | Status | |
| --- | --- | --- |
| E2 | Invariant | Of a module it sees only the commands and queries in `Contracts`, never the facade, the events or anything inside the module. Modules never depend on it. |
| E3 | Invariant | No business logic: only the shape of the input, coarse-grained authorization, mapping and composition. |
| E4 | Invariant | One endpoint dispatches at most one command. A write that spans several modules is carried out by events or by a process manager inside a module. |
| E5 | Invariant | Reads are composed only by identifier and in batches (for example `GetCustomersByIds`). |
| E6 | Invariant | A list that filters, sorts or paginates over data from several modules needs a read model in one module, not composition in the delivery layer. |
| E7 | Invariant | A mapper in the delivery layer translates contract DTOs into the channel's response. A module does not know the shape of an API response. |

Besides `Contracts`, the delivery layer uses the shared kernel: it dispatches through the bus interfaces, generates identifiers through the `UuidFactory` port, answers through the JSON replies of `Shared\UserInterface\Http\Response`, and recognises failures by the shared failure types (see [Error handling](#error-handling)).

### Layout of a channel

A channel groups its endpoints by resource. `src/Delivery/<Channel>/<Resource>/` holds `Controller/`, one invokable controller per endpoint, `Request/` and `Response/`. A response DTO is a `readonly` class made from the contract DTO by a named constructor, such as `LeadResponse::fromView(LeadView)`; that constructor is the mapper of E7. What the resources of a channel share sits beside them: `ProblemDetails/` (the error format), `Resource/` (the identifier in the path, the body of a created resource, and the money object that more than one resource reads and answers), `OpenApi/` (the attributes the channel uses to describe itself, [ADR 0025](adr/0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md)) and `Security/` (its authentication, [ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)).

### Authentication

Authentication is a convention of a channel (E3), so it lives in the channel and in its `config/`, and no module knows it. The `Api` channel is an OIDC resource server: Symfony's stateless firewall for `/api/v1` and every path under it verifies the JWT access token of every request against the identity provider's published keys, and the channel's `Security/` turns the token's subject into an `AuthenticatedRepresentative`, which carries a `SalesRepId`. Its 401 answers are problem details rendered through `JsonReplyRenderer`, like every other error of the channel. A command or query never receives the caller implicitly: when a use case needs a representative, the endpoint puts one in the command as a value, like any other input. The firewall, the token rules and the routes that stay public are described in the [API document](04-api.md#authentication) and decided in [ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md).

### JSON replies

Every HTTP entry point answers in JSON through one mechanism in `Shared\UserInterface\Http\Response` ([ADR 0026](adr/0026-json-replies-through-the-shared-kernel.md)). A controller returns a typed response DTO, which is answered with 200, or a `JsonReply` built by a named constructor: `ok`, `created(body, location)`, `accepted`, `noContent`, `withStatus(body, status)`, or `problem(problem, status, headers)` for `application/problem+json`. It never builds a `Response` itself. The `kernel.view` listener `RenderControllerResultAsJson` renders both through `JsonReplyRenderer`, which encodes with Symfony's Serializer and the same JSON options for every answer. The delivery layer and `Shared\UserInterface` may use these classes; a module's `UserInterface` may not yet, because no module has an HTTP entry point.

## Communication between modules

| Rule | Status | |
| --- | --- | --- |
| I1 | Default | Synchronous: the facade from `Contracts`. The owning module implements it in its `Application` layer; the consumer wraps it in an adapter in `Infrastructure/Acl/` behind a port of its own. No call chains: a facade implementation never calls another module. |
| I2 | Default | The facade reads. A side effect in another module travels asynchronously: private domain event, public integration event, outbox, asynchronous transport. |
| I3 | Invariant | The integration event is stored in the same transaction as the aggregate change (transactional outbox, [ADR 0003](adr/0003-transactional-outbox-for-integration-events.md)). |
| I4 | Invariant | Consumers are idempotent and tolerate messages that arrive out of order. |
| I5 | Invariant | No transaction spans several modules. Consistency between modules is eventual. |
| I6 | Default | Integration events leave the outbox through the relay, which publishes them to one exchange on the message broker. A consuming module reads them from its own queue, which it declares with its bindings in its own `config/`; its handlers hear that queue and no other ([ADR 0012](adr/0012-rabbitmq-behind-the-outbox.md)). |
| I7 | Default | Outside PHP an integration event is a JSON body under a stable name, `<module>.<event>.v<version>`, with plain headers. Nothing on the wire names a PHP class. The publishing module registers the name in its `Infrastructure/Messaging/` ([ADR 0013](adr/0013-wire-format-of-integration-events.md)). |
| I8 | Default | A module may send a message to itself through the outbox: a module-private message, a class in its `Application` that is published, carried and named like an integration event (I3, I6, I7), bound to the module's own queue and handled by its own handlers only. It is never part of `Contracts` ([ADR 0031](adr/0031-module-private-messages-through-the-outbox.md)). |

I2 protects I5: a facade call runs on the caller's connection, so a facade that wrote from inside a command would pull another module's change into the caller's transaction. A deviation from I2 has to show that I5 still holds.

### Kinds of message

| | Domain event | Integration event | Module-private message |
| --- | --- | --- | --- |
| Audience | Own module | Other modules | Own module, after the commit |
| Location | `<Module>/Domain/Event` | `<Module>/Contracts/Event` | `<Module>/Application/<Purpose>`, such as `Application/Projection` |
| Content | Value objects | Scalars only, versioned by class name | Scalars only, versioned by name |
| Type | Implements `DomainEvent` | A plain DTO with a registered name | A plain DTO with a registered name |
| Delivery | Synchronous, same transaction | Asynchronous: outbox, relay, broker, the consumer's queue | Asynchronous: outbox, relay, broker, the module's own queue |

A private message is how a module acts on its own change after the commit without the action being lost or invented: today `Sales` uses `DealProjectionDue` to feed its projection (Q7). Its name is visible on the exchange, but it is no contract: no other module may bind or handle it, and only the module decides when it changes.

### Flow of a lead conversion

```
POST /api/v1/leads/{id}/convert        Delivery/Api controller
  └─ ConvertLead (Leads/Contracts/Command) ─► ConvertLeadHandler ─► Lead::convert() records LeadConverted
       └─ same transaction:
            Leads EventHandler maps LeadConverted ─► LeadConvertedV1 ─► EventBus ─► outbox table
       └─ commit
  ◄─ 202 Accepted with customerId and dealId

relay (messenger:consume outbox)
  └─ publishes leads.lead_converted.v1 to the exchange crm.events, then removes it from the outbox

worker (consumes the modules' queues)
  ├─ queue crm.customers ─► Customers: RegisterCustomerOnLeadConverted ─► RegisterCustomerFromLead command
  └─ queue crm.sales     ─► Sales:     OpenDealOnLeadConverted         ─► OpenDealFromLead command
```

### Flow of a change into the deals projection

```
POST /api/v1/deals/{id}/advance         Delivery/Api controller (or a command a consumer dispatched, such as OpenDealFromLead)
  └─ AdvanceDeal ─► AdvanceDealHandler ─► Deal::advance() records DealAdvanced, a DealEvent
       └─ same transaction:
            Sales EventHandler RequestDealProjection ─► DealProjectionDue ─► EventBus ─► outbox table
       └─ commit
  ◄─ 204 No Content

relay      ─► publishes sales.deal_projection_due.v1 to crm.events
worker     ─► queue crm.sales ─► Sales: ProjectDeal ─► reloads the deal from sales.deal, version included
                                                    ─► writes it to the alias crm_<env>_sales_deals under that version

GET /api/v1/deals ─► ListDeals ─► the read model searches the alias; PostgreSQL when the index cannot answer
```

### Publishing

A module publishes an integration event from a handler of its own domain event: the handler builds the event from the domain event and passes it to `EventBus::publish`. The event bus sends every integration event to the outbox, a Messenger Doctrine transport on the application's database connection, so the event is stored atomically with the aggregate change (I3). No routing is configured per message. Publishing outside a transaction, and publishing an event that has no registered name, are rejected before anything is stored.

The module registers the names of its events in a class in `Infrastructure/Messaging/` that implements `IntegrationEventMap`, a map from name to class. The name follows from the class name (`LeadConvertedV1` of `Leads` is `leads.lead_converted.v1`) when the event is introduced, and never changes afterwards, even if the class is renamed or moved.

A module-private message (I8) is published the same way, from a handler of one of the module's own domain events, and its name is registered in the same map. The name has the same form, `<module>.<message>.v<version>`, and is just as permanent, because a message under it may wait in the outbox, on the broker or in the failure transport: `DealProjectionDue` of `Sales` is `sales.deal_projection_due.v1`. The class lives in the module's `Application`, so Deptrac keeps every other module from naming it.

### Relay

The relay is a worker that consumes the outbox. It publishes each event to the exchange `crm.events` with the event's name as the routing key, waits for the broker to confirm it, and only then removes the row. While the broker cannot be reached, events wait in the outbox and no request fails; the relay keeps retrying.

### Consuming

A module that consumes integration events declares one transport in its `config/packages/messenger.yaml`, named after the module in snake case: its queue `crm.<module>` on the broker, bound to the exact names of the events it handles. Its handlers live in `Application/EventHandler/`, implement `EventHandler`, and take the publishing module's event class as their argument. The wiring binds every such handler to the module's own transport, so a handler in `Customers` never runs for the copy of an event that arrived in the queue of `Sales`.

A module that sends itself private messages binds their names to the same queue, and its handlers of them live in the same place. Only the module that registered a private message may bind its name: the cache warmup fails when a transport binds the name of another module's private message.

The queue is of the quorum type with `x-delivery-limit: -1`: without a dead-letter exchange the broker would silently drop a message at its default delivery limit. A handler that fails is retried three times with a growing pause, on its own queue only, and then moved to the failure transport with its error, where it waits for an operator. A failure that the adapter marks as recoverable, because a backing service is away and the message will succeed once it is back, is retried without limit instead, with the pause capped by the transport's `max_delay`; the projector of `Sales` does this while Elasticsearch cannot be reached. Such a message never reaches the failure transport, and its retries pass through the delay exchange, so the queue keeps flowing. There is no dead-letter exchange; the failure transport is the only place a given-up message goes, an undecodable one included, with its original body and headers. A message that fails again when an operator retries it stays there. A module's transport is shown in the [infrastructure document](05-infrastructure.md#a-modules-transport).

### Guarantees

Delivery is at-least-once from the commit to the handler: the relay may publish an event twice, the broker may deliver it twice, and a retried event may arrive after a later one. I4 is the consumers' answer to all three. An event that no queue is bound to is dropped by the exchange, so a module that subscribes later does not receive older events.

A consumer that creates an aggregate is idempotent through the identifier the event carries for it, not through the message's `id` ([ADR 0029](adr/0029-consumers-are-idempotent-through-the-carried-identifier.md)). The handler of the command it dispatches does nothing when the repository already has an aggregate with that identifier. Two deliveries handled at the same time both pass that check; the module names the violation of the table's primary key in its `UniqueIndexFailures`, so the second fails as a `Conflict`, is retried, and then finds the aggregate.

A consumer that writes a projection is idempotent through the aggregate's version (Q7): it writes the current state under that version, and the projection refuses anything not newer.

The names of the exchanges and queues, the retry settings and the worker processes are listed in the [infrastructure document](05-infrastructure.md#messaging).

## Persistence

- PostgreSQL with Doctrine ORM for aggregates. Mapping is by the attributes of `Doctrine\ORM\Mapping` on the Domain classes, the only vendor code a Domain class may name; Deptrac allows the column-mapping attributes alone, no association ([ADR 0036](adr/0036-doctrine-mapping-attributes-on-domain-classes.md)).
- Value objects map as embeddables or custom DBAL types. The types of the shared kernel's value objects, and the base class for identifiers, live in `Shared/Infrastructure/Persistence/Type`. `Money` is one `jsonb` column, because Doctrine cannot read an embeddable as `null` ([ADR 0021](adr/0021-money-in-one-jsonb-column.md)). The name of a DBAL type is global, so a module's own types carry its name as a prefix (`leads_company_name`); only the types of the shared kernel have none.
- A module's tables live in its own schema, named after the module in snake case (`leads.lead`, `sales.deal`). Tables that belong to no module are owned by `Shared` on the same terms: the outbox and the failed messages live in the schema `shared` and are created by migrations in `Shared/Infrastructure/Persistence/Migrations`.
- A module's migrations live in `Infrastructure/Persistence/Migrations`, in that namespace, and touch only its own schema. A migration never relies on another module's migration having run: across modules the order of execution is alphabetical by namespace, not chronological.
- Aggregates carry a version column for optimistic locking. The aggregate exposes it read-only; only persistence advances it.
- Repositories expose only what the write side needs: `get(Id)`, `save(Aggregate)`, and the occasional existence check. `get` throws a not-found domain exception. A repository never flushes: the command pipeline does, and it collects the events of the aggregates before the write, so a repository that flushed a removal itself would lose the events of the removed aggregate.

## Module configuration

Every top-level directory of `src/` wires itself. Its `config/` mirrors the application's:

| File | Holds |
| --- | --- |
| `config/services.yaml` | The services of its `Application`, `Infrastructure` and `UserInterface` classes. `Domain`, `Contracts` and the migrations are not services. |
| `config/routes.yaml` | The import of its own controllers. A channel sets its path and name prefixes here. |
| `config/packages/*.yaml` | Its slice of bundle configuration: its Doctrine mapping, its migrations path, its queue on the message broker. |

The application's `config/services.yaml` and `config/routes.yaml` only import these files by pattern. `config/packages/` keeps what is truly application-wide.

The file names are exact, because a file the pattern does not match is skipped without an error. There is no `services.php`, no `services_test.yaml` and no `packages/test/` in a module: a setting for one environment goes under `when@<env>` inside the file. A test fails when a `config/` directory holds any other file or lacks `services.yaml`. A directory that serves routes needs its `routes.yaml`; without it its controllers answer 404. Route names are unique across the application, so a directory prefixes its own.

Two things are wired for the whole application and need nothing from a module: the bus a handler joins, which follows from the marker interface it implements, and the queue a consumer hears, which follows from its module.

Test-only wiring is not module configuration. Fixtures and doubles from `tests/Fixture/` are registered in the application's `config/services_test.yaml` and `config/packages/test/`, which the kernel loads only in the `test` environment. These files add nothing from `src/` to the container, and no file under `src/` refers to `tests/` ([ADR 0017](adr/0017-test-only-wiring-in-the-application-configuration.md)).

## Identifiers

UUID v7, generated at the entry point before a command is dispatched and passed in the command as a string ([ADR 0005](adr/0005-application-generated-uuid-v7.md)). The generator is the `UuidFactory` port of `Shared\Application`, whose `create()` answers the RFC 4122 string of a new UUID v7; `Shared\Infrastructure\Uid\SymfonyUuidFactory` implements it, and `src/Shared/config/packages/uid.yaml` pins the version to 7 ([ADR 0027](adr/0027-uuid-factory-port.md)). This keeps commands free of return values and lets the API answer with the new resource's location immediately.

D4 and this section concern the identifiers the application generates for its aggregates. A sales representative is no aggregate of the application: the identity provider owns representatives and gives them their identifiers, so `SalesRepId` accepts a UUID of any version, and the constraints and the OpenAPI description of an `ownerId` say the same ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)).

## Error handling

- A domain rule violation throws a specific exception. Each one extends a failure type of the shared kernel and carries a stable, machine-readable code such as `lead-not-qualified`.
- A failure crosses a module boundary only as those shared types. The delivery layer never names a module's exception class.
- Each channel decides how a failure looks to its client. The `Api` channel has one listener that converts failures to RFC 9457 problem details: the failure type gives the status and the code gives the problem `type`, as described in the [API document](04-api.md) and [ADR 0022](adr/0022-request-mapping-and-problem-details-in-the-api-channel.md). The listener renders its `Problem` as a `JsonReply::problem` through the shared `JsonReplyRenderer`, like every other JSON answer ([ADR 0026](adr/0026-json-replies-through-the-shared-kernel.md)). A request the firewall refuses never becomes an exception the listener sees: the channel's `BearerChallenge` answers it with a 401 problem built by the same `ProblemFactory` and rendered the same way ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)). Controllers contain no `try`/`catch`. A failure, a request the channel refuses to map, and a refused token are logged at the level `info`, so that a refused request does not look like a defect.

The failure types ([ADR 0010](adr/0010-bus-contracts-and-shared-failure-types.md)):

| Type | Namespace | Meaning | Status in the `Api` channel |
| --- | --- | --- | --- |
| `Failure` | `Shared\Domain\Failure` | Abstract base of all; carries the code as `failureCode` | |
| `NotFound` | `Shared\Domain\Failure` | The thing that was addressed does not exist | 404 |
| `Conflict` | `Shared\Domain\Failure` | The operation is not allowed in the current state, breaks a uniqueness rule, or lost a race | 409 |
| `InvalidValue` | `Shared\Domain\Failure` | A value that was given breaks a rule | 422 |
| `ValidationFailed` | `Shared\Application\Failure` | An `InvalidValue` raised by the bus: the command or query breaks a constraint. Code `validation-failed`; carries the list of violations, each a `Violation` with `property` and `message` | 422, with the violations |
| `ConcurrentModification` | `Shared\Application\Failure` | A `Conflict` raised by the bus: the optimistic lock of an aggregate failed. Code `concurrent-modification` | 409 |

The first four are abstract, and a module's exception extends one of the three categories. The last two are concrete and belong to the buses. The value objects of the shared kernel raise concrete `InvalidValue` failures of their own, listed in the [domain model](02-domain-model.md#shared-kernel). An exception that is not a `Failure` is an unexpected error.

## Validation

Two levels with different jobs:

- **Input validation** (shape, types, formats). Constraints are attributes on the command or query and are checked by the bus, so they hold for every entry point, not only for HTTP. A request DTO in an entry point checks only what the channel adds, such as how the payload is read. In the `Api` channel its OpenAPI attributes restate the command's rules for the client, without checking them; the channel's tests and `make api-fuzz` keep the two in step ([ADR 0025](adr/0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md)). The bus reports every violation at once, as `ValidationFailed`; a violation names the property by its path on the command or query. Failures return 422. A constraint may accept a value that the value object then refuses, where the exact rule cannot be declared (an unknown currency code, a rare malformed address); the failure of the value object has the same status, without a violation. It may also be a little narrower: an address at an IP literal, which `Email` accepts, is refused by the constraint.
- **Invariants** in value objects and aggregates. Failures return 409 or 422 depending on the rule. The domain never relies on input validation having run.

Events are not validated: a domain event is built by an aggregate, and an integration event either by a module or from a message whose shape the wire format already checked.

## Enforcement

Every rule should be enforced automatically where that is possible. This table is the honest state; a rule listed under "Review" is checked by the `code-reviewer` agent or a human and by nothing else.

| Enforced by | Rules |
| --- | --- |
| Deptrac (`make deptrac`, part of `make qa` and CI) | L2, with the fence around the backing-service clients and the layer `SharedHttpResponse`, the only part of `Shared\UserInterface` the delivery layer reaches; L3 in part (what `Shared` may import); B1, B5, C1, C4, D1, Q2, E2; I1 in part (only ACL adapters reach a facade); the OpenTelemetry API only in `Shared\Infrastructure\Telemetry` |
| `ModuleConfigurationTest` | Every top-level directory of `src/` has its `config/services.yaml` and no configuration file the application would skip, and one that has controllers has its `config/routes.yaml` |
| `ModulePersistenceTest` | B2 for foreign keys in the database and for ORM associations; B3 and B4: every mapped table is in the schema of its module, and a migration names no schema of another top-level directory |
| ECS (`make cs`), Rector, PHPStan | Language-level coding rules; D2 in part: every class is `final` unless it is abstract (Slevomat's sniff in ECS), and every class in `Domain`, `Application` and `Contracts` and in a channel's `Request` and `Response` is `readonly` unless it is an aggregate or an exception (the project's `InnerLayerClassesAreReadonlyRule` in PHPStan); C2: `Contracts` hold only `final readonly` DTOs of scalars and of the module's own DTOs, and a facade interface with such signatures (the project's `ContractsCarryOnlyScalarsRule` in PHPStan, [ADR 0035](adr/0035-phpstan-rules-for-contracts-and-readonly-classes.md)); code without comments (the project's `NoCommentSniff` in ECS, [ADR 0023](adr/0023-code-explains-itself-without-comments.md)); see [06-quality-standards.md](06-quality-standards.md) |
| The container build and the cache warmup | One handler per command and per query: two handlers for one command or one query fail the build of the container (`BusWiring`). I7 in part: a malformed event name (not `<module>.<event>.v<version>` in lower-case snake case), a name or a class registered twice, a registered class that does not exist, and an event whose public properties are not exactly its promoted constructor parameters of scalar types fail the cache warmup (`IntegrationEventTypes`, `IntegrationEventTypesWarmer`). I6 in part: a handler of an integration event whose module declares no transport fails the build, and one whose event is missing from the `binding_keys` of that transport, or a binding key that is a pattern or no registered name, fails the cache warmup. I8 in part: a transport that binds the name of another module's private message fails the cache warmup |
| The buses, at run time, with integration tests that prove each guard | Q1 for state in PostgreSQL (read-only transaction); Q3 in part (one aggregate records events, no command inside a command); D6 (events are published after the write, inside the transaction); I3 and I8 (an integration event or private message is stored only inside a transaction, and a failed command leaves the outbox empty); I6 in part (a consumer hears only its module's queue); I7 in part (an event without a registered name cannot be published) |
| `ConversionReachesCustomersTest`, `ConversionReachesSalesTest`, `DealProjectionReachesTheIndexTest`, `ContractEventNamesTest` | I6 for bindings: an event published by `Leads` reaches the handler of `Customers` and that of `Sales`, and the private message of `Sales` reaches its projector, through the outbox, the relay and the queue. I7 and I8 for names: every class in a module's `Contracts\Event` has a registered name, a new one is the name its class name implies, every registered name, private ones included, is on the list of names published so far, and a name once published stays registered |
| `DealListContract`, run against the PostgreSQL and the Elasticsearch read model | Q7 for the deals list: both implementations answer every case of the list alike |
| Unit tests | Domain invariants; idempotency of consumers (I4), one test per consumer; Q7 in `Sales`: every domain event of the module implements `DealEvent`, so every change reaches the projection (`DealEventsTest`) |
| Review | L1, L4, B2 for joins in SQL, C3, D2 apart from `final` and `readonly`, D3 to D5, Q1 for state outside PostgreSQL, Q3 where no event is recorded, Q4 to Q6, the rest of Q7, E1, E3 to E7, I2, I5, the rest of I6 to I8 |

`make migration MODULE=` limits a generated diff to the module's schema. That keeps a correct mapping's migration clean; that the mapping puts a table in the right schema is checked by `ModulePersistenceTest`.

Which of the reviewed rules a tool could check, and what that needs, is tracked in [06-quality-standards.md](06-quality-standards.md#architecture-rules-without-automatic-enforcement).
