---
paths:
  - "src/*/Application/**"
---

# Application layer

Digest for these paths. The binding text is `docs/03-architecture.md` ("CQRS", "Dependency rules", "Communication between modules").

- **L2, invariant.** Import only the module's own `Domain` and `Contracts`, `App\Shared\Domain` and `App\Shared\Application`. No HTTP, SQL, Doctrine or Messenger. Another module's `Contracts\Event` may be named in `EventHandler/` and nowhere else.
- The only vendor namespace allowed is `Symfony\Component\Validator\Constraints`, as attributes on commands and queries (ADR 0009).
- **Q2.** Dispatch through the `CommandBus`, `QueryBus` and `EventBus` interfaces: `dispatch($command)`, `ask($query, Result::class)`, `publish($event)`. A handler is invokable, takes its message as its only argument, and joins its bus by implementing `CommandHandler`, `QueryHandler` or `EventHandler`; do not use `#[AsMessageHandler]`.
- **Q3.** A command handler returns `void`, loads one aggregate, calls one method, saves it. A condition on aggregate state belongs in the aggregate, not in the handler. No command is dispatched inside a command, neither from its handler nor from a handler of one of its domain events; the bus rejects it, and it rejects a command in which more than one aggregate recorded events.
- **Q1, invariant.** A query never changes state; the bus runs it in a read-only transaction, so a write to PostgreSQL fails. **Q4.** A query handler returns one `readonly` DTO through a read port defined here and implemented in `Infrastructure/ReadModel`; it never loads an aggregate and never returns `null`, a scalar or a bare array. A missing resource is a `NotFound` failure. A read port served by a projection is implemented in `Infrastructure/Search` (ADR 0030).
- The buses raise two failures of their own, `ValidationFailed` and `ConcurrentModification` (`App\Shared\Application\Failure`). A handler does not catch them.
- An integration event is published by a handler of the module's own domain event, in `EventHandler/`, through `EventBus::publish`, inside the command's transaction (I3). Publishing outside a transaction, or an event without a registered name, is rejected.
- **I8.** A module-private message is a `final readonly` class of scalars in `Application/Projection/`, never in `Contracts`. It is published from a handler of the module's own domain event through `EventBus::publish`, inside the transaction, and handled in `EventHandler/` by this module only (ADR 0031).
- **Q7.** A projector reloads the current state, version included, through a port in `Application/Projection/`; the message carries no state. A query reads a projection through its read port and never writes to it (ADR 0030).
- **C3.** A command or query stays here unless an entry point outside the module uses it; then it lives in `Contracts`.
- **B1, invariant.** Another module's integration event is handled in `EventHandler/`. Another module's facade is never named here: define a port of your own and let `Infrastructure/Acl/` implement it.
- **I4, invariant.** A handler of an integration event or of a module-private message is idempotent and tolerates events that arrive out of order; it has a unit test that handles the same event twice.
- The facade from the module's `Contracts` is implemented here. It reads only, and it never calls another module (I1, I2).
- Handlers are unit tested with in-memory repositories and a fixed clock, in `tests/Unit/<Module>/Application`.
