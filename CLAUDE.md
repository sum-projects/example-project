# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Showcase CRM REST API (lead-to-deal pipeline): Symfony, CQRS, DDD, Docker, built as a modular monolith and developed with a team of Claude Code subagents.

**Every milestone, M1 to M6, is done:** the Docker environment with PostgreSQL, RabbitMQ, Redis and Elasticsearch, a Symfony 8.1 skeleton on PHP 8.5 with Doctrine, the QA tooling, `/health`, the three buses, the outbox with its relay, observability, the shared kernel (`Identifier`, `Money`, `Email`, `SalesRepId`, `Clock`, `UuidFactory`), the shared JSON replies of HTTP entry points, the modules `Leads`, `Customers` and `Sales`, the `worker` service, the first integration event (`LeadConvertedV1`) and the `Api` channel with its endpoints and their OpenAPI description exist; the production image is configured only by its environment (ADR 0032), every backing service takes credentials over TLS (ADR 0033), the channel is authenticated by OIDC access tokens that Keycloak issues and the API verifies offline (ADR 0034), and every module holds the mutation threshold on its own. `docs/` is the source of truth. Do not start a milestone from [docs/08-roadmap.md](docs/08-roadmap.md) until the user asks. If code and docs disagree, resolve it in the same change (update the doc or add an ADR).

## Language

- Everything in the repository is English: code, comments, docs, commits, agent definitions.
- Talk to the user in Polish. Polish text goes into files only on explicit request.

## Working mode

- Ask through AskUserQuestion early and often: for an unclear requirement, an architectural decision, a choice between variants, a change that is hard to undo, installing a dependency, and any deviation from an invariant. Give 2 to 4 options, the recommended one first, each with a short justification. One question too many is better than a guess.
- Do not ask what the code or the documentation can answer.
- Before working in an area, read its rules in [docs/03-architecture.md](docs/03-architecture.md). The files in `.claude/rules/` load the digest for the paths you touch.
- Check anything version-dependent in the official documentation for the version installed here, not from memory.
- Do not add anything beyond the scope of the task: no code, package, tool or empty directory "for later".
- If a rule does not hold up in practice, propose changing it: a question, then an update to the documentation and an ADR. Never work around it silently.
- End every task with feedback: what was done, where and why you deviated from a default, the risks you noticed, and the changes to the rules you propose.

## Where to look

| Topic | Doc |
| --- | --- |
| Business process, scope | [docs/01-product-overview.md](docs/01-product-overview.md) |
| Aggregates, invariants, events | [docs/02-domain-model.md](docs/02-domain-model.md) |
| Architecture rules with reasoning: modules, layers, contracts, entry points, CQRS, where code goes | [docs/03-architecture.md](docs/03-architecture.md) |
| Endpoints, error format | [docs/04-api.md](docs/04-api.md) |
| Docker, all `make` targets, persistence, messaging, platform services, observability | [docs/05-infrastructure.md](docs/05-infrastructure.md) |
| Coding rules, testing strategy, definition of done, enforcement gaps | [docs/06-quality-standards.md](docs/06-quality-standards.md) |
| Subagents, model routing, delegation flow | [docs/07-agent-workflow.md](docs/07-agent-workflow.md) |
| Why decisions were made | [docs/adr/](docs/adr/) |

## Commands

Everything runs in Docker through the Makefile; never run PHP, Composer or QA tools on the host.

```
make up                        # start the stack
make up-observability          # the same with Grafana, Loki, Tempo, Prometheus and tracing on
make qa                        # full gate: cs (ECS), rector, stan, deptrac, test
make cs-fix rector-fix         # apply the mechanical fixes
make test FILTER=LeadTest      # single test; FILE=path for a single file
make migration MODULE=Leads    # generate a migration for one module's schema
make messaging-setup           # declare the exchanges and queues on RabbitMQ
make api-fuzz                  # Schemathesis against the running stack, from /api/doc.json
make prod-check                # build the production image and check it against the running stack
make token                     # an access token of crm-tools for manual calls
```

A task is finished only when `make qa` passes.

## Architecture rules

This is a digest. The binding text, the reasoning and the defaults are in [docs/03-architecture.md](docs/03-architecture.md); the identifiers match. `L1` to `I8` are rules; `M1` to `M6`, and `M1b`, are roadmap milestones.

**Invariants.** Deviating from one needs the user's approval before the change.

- **L1** A module is a bounded context in `src/<Module>/`; its boundary follows business language and processes, not tables. `Shared` and `Delivery` are not modules.
- **L2** Dependencies point inward: `Domain` on `Shared\Domain` only; `Application` on its own `Domain` and `Contracts`; `Infrastructure` and `UserInterface` on the inner layers. Only `Infrastructure` outside `Acl/` names a client of a backing service: Doctrine, PDO, Elasticsearch, Redis, AMQP, Messenger (ADR 0018). The delivery layer and `Shared\UserInterface` may also use `Shared\UserInterface\Http\Response` (ADR 0026).
- **L3** `src/Shared/` is a minimal shared kernel with no business logic.
- **B1** A module uses another module only through its `Contracts`: the facade from an adapter in `Infrastructure/Acl/`, integration events in `Application/EventHandler/`.
- **B2** No foreign keys, joins or ORM relations between modules; identifiers only.
- **B3** Each module owns its tables and its migrations.
- **B5** Boundaries are checked by Deptrac in CI, not by convention.
- **C1** Other modules use only the facade and the events; outside the owning module, commands and queries in `Contracts` are for the delivery layer alone.
- **C2** No domain types in `Contracts`: `readonly` DTOs of scalars and identifiers.
- **D1** `Domain` has zero dependencies on the framework, the ORM or infrastructure, except the ORM's column-mapping attributes (ADR 0036).
- **Q1** A query never changes state.
- **E2** to **E7** Of a module, the delivery layer sees only the commands and queries in `Contracts`; it holds no business logic; dispatches at most one command per endpoint; composes reads only by identifier and in batches; leaves cross-module lists to a read model in one module; and maps contract DTOs to the channel's response itself.
- **I3** An integration event is stored in the same transaction as the aggregate change (outbox). **I4** Consumers are idempotent and tolerate out-of-order messages. **I5** No transaction spans several modules.

**Defaults** (L4, B4, C3, C4, D2 to D6, Q2 to Q7, I1, I2, I6 to I8). A better solution for the case at hand may replace one; report the deviation with its reasoning and record it as an ADR.

## Where an entry point goes (E1)

Decide in order:

1. It composes data or triggers use cases from more than one module: `src/Delivery/<Channel>/`.
2. It belongs to a channel with its own contract towards a client (the REST API, an admin API, a partner API): `src/Delivery/<Channel>/`, even for a single module.
3. It is a technical adapter of one module (a webhook of a system that module integrates with, its maintenance command, its scheduler task): `src/<Module>/UserInterface/`.
4. It is a technical entry point of no module (the health endpoint): `src/Shared/UserInterface/`.
5. No clear fit: ask the user.

## Rules that are easy to break

- Command handlers return nothing and change one aggregate per transaction; query handlers return DTOs via DBAL, never aggregates. The deals list of `Sales` reads an Elasticsearch projection instead (ADR 0030); a projection (Q7) is fed only through the outbox, written under the aggregate's version, never written by a query, and rebuilt from the module's tables.
- A query is asked with `ask($query, Result::class)` and answers with one `readonly` DTO; a missing resource is a `NotFound` failure, never `null`.
- No command is dispatched inside another command, neither from its handler nor from a handler of its domain events. A second aggregate changes in reaction to an integration event, in a transaction of its own.
- An integration event is published through `EventBus` from a handler of a domain event, never outside a transaction. Its name (`<module>.<event>.v<version>`) is registered in the module's `Infrastructure/Messaging/` and never changes. A module-private message (I8, ADR 0031) travels the same way, lives in the module's `Application/`, never in `Contracts`, and only its own module binds and handles it.
- Aggregates change only through intention-revealing methods that guard invariants; no setters.
- `Application` and `Contracts` name no vendor code except validation constraints as attributes on commands and queries; handlers join a bus by marker interface, not by `#[AsMessageHandler]`.
- A module wires itself in `src/<Module>/config/`; the application's `config/` registers no module services or routes. A consuming module declares its queue there, in `packages/messenger.yaml`, bound to exact event names.
- Test-only wiring lives in `config/services_test.yaml` and `config/packages/test/`, never under `src/`.
- The project tracks the newest stable PHP and Symfony (versions in `composer.json`). Write with their current features, not older idioms; `make rector` and `make cs` enforce what can be automated.
- Every PHP file starts with `<?php declare(strict_types=1);` on one line.
- No comments in PHP (ADR 0023): names explain the code, a doc comment declares types only, and a reason no name can carry goes into `docs/` or an ADR. ECS fails on any comment; configuration files keep short comments on why.
- A controller returns a response DTO or a `JsonReply` from `Shared\UserInterface\Http\Response`, never a `Response` it builds (ADR 0026). Request and response DTOs sit in the resource's `Request/` and `Response/`.
- Every endpoint of the `Api` channel is described for OpenAPI by attributes on its controller and DTOs; channel tests validate every exchange against `/api/doc.json` (ADR 0025).
- New identifiers come from the `UuidFactory` port, which answers a UUID v7 string (ADR 0027). `SalesRepId` alone accepts a UUID of any version, because the identity provider issues it (ADR 0034).
- Every route under `/api/v1/` needs a bearer token; the firewall in `src/Delivery/config/packages/security.yaml` is the only security configuration. Every endpoint of the `Api` channel carries `#[UnauthorizedResponse]`. The token's `sub` is the caller's `SalesRepId`, never an implicit input of a command: a representative a use case needs is a value in the request (ADR 0034).

## Commits

Conventional Commits with the module as scope, e.g. `feat(leads): qualify a lead`; one logical change per commit. Details: [docs/06-quality-standards.md](docs/06-quality-standards.md#git).

## Agents

Subagents in `.claude/agents/` each pin their own model, so pick the agent and never pass a model override: `architect`, `domain-developer` and `code-reviewer` (opus), `infrastructure-developer`, `test-engineer` and `docs-writer` (sonnet), `qa-runner` (haiku). Do trivial edits directly. A subagent cannot ask the user: it reports the question, and the main session asks.
