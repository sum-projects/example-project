# 0011. Middleware that enforces the write and read rules

Status: Accepted (2026-11-15)

## Context

Several rules of the write and the read side were checked by review only: a query never changes state (Q1), one command changes one aggregate in one transaction (Q3), domain events are published after the write and in the same transaction (D6), and an integration event is stored in the transaction of the aggregate change (I3). The quality standards listed Q1 and Q3 as waiting for the buses. The buses are being built, so the question is what their middleware guarantees.

Two things were also undecided: how the events an aggregate recorded reach the event bus, and what happens when a handler dispatches another message.

## Decision

Each bus keeps Messenger's default middleware and adds its own between the defaults and the handler, in this order:

| Bus | Middleware |
| --- | --- |
| `command.bus` | tracing, validation, transaction, domain event dispatch |
| `query.bus` | tracing, validation, read-only transaction |
| `event.bus` | tracing, outbox relay, check for an unhandled consumed event |

Tracing is described in [ADR 0016](0016-observability-with-opentelemetry.md), the relay in [ADR 0012](0012-rabbitmq-behind-the-outbox.md).

**Validation** checks the message against the constraints declared on it and throws `ValidationFailed` with every violation ([ADR 0010](0010-bus-contracts-and-shared-failure-types.md)). The handler is not called and no transaction is opened.

**Transaction** opens a transaction on the application's connection, lets the rest of the pipeline run, writes what is still pending and commits. Any exception rolls the transaction back. It also:

- rejects a command that is dispatched while another command is being handled, with a `LogicException`;
- turns a failed optimistic lock into `ConcurrentModification`;
- leaves the unit of work empty when it is done, on success and on failure, and replaces an entity manager that a failed write closed;
- fails the command with `TransactionLost`, before anything is written, when the connection and with it the transaction was lost on the way. Otherwise the ORM would reconnect and commit the change without its events.

**Domain event dispatch** runs after the handler, inside the transaction. It writes the pending changes, takes the recorded events from every aggregate the unit of work manages, including one that is being removed, and publishes them on the event bus in the order they were recorded. It repeats until no aggregate has an event left. If more than one aggregate recorded events during one command, it throws a `LogicException`.

**Read-only transaction** runs the query handler in a transaction that PostgreSQL treats as read-only, and ends it without committing. Inside a command it is a savepoint, so the query sees the command's uncommitted writes and the command can write again afterwards.

**Publishing an integration event** requires an open transaction on the application's connection. Without one, `EventBus::publish` throws a `LogicException`.

What a nested dispatch does:

| Message | Dispatched from | Result |
| --- | --- | --- |
| Command | An entry point, or a handler of an integration event | Its own transaction |
| Command | Inside another command: its handler, or a handler of one of its domain events | Rejected |
| Query | Anywhere | Read-only; inside a command it sees that command's writes |
| Domain event | The command pipeline, from the aggregate | Handlers run inside the command's transaction; a failing handler fails the command |
| Integration event | A handler of a domain event | Stored in the outbox, in the command's transaction |
| Integration event | Anywhere without an open transaction | Rejected |

## Consequences

- Q1 is enforced for everything in PostgreSQL: a query handler that writes fails in the database. State kept elsewhere (the cache, a search index) stays a review point.
- Q3 is enforced: a second aggregate that records an event, or a second command inside the first, stops the command. Q3 is a Default; a deviation now needs an ADR and a change to this middleware. Changing a second aggregate without recording an event is still possible and is caught only by review.
- D6 holds by construction, and no repository or handler hands events over. An aggregate the ORM does not manage is not seen; a module that persists without the ORM publishes through `EventBus` itself.
- I3 has a guard on the publishing side in addition to its test: the outbox cannot be written outside a transaction.
- A follow-up on another aggregate, even in the same module, must travel through the outbox. That is the price of one aggregate per transaction, and the reason it is kept.
- Every query costs a transaction, three extra statements. Accepted for the guarantee.
- The domain event dispatch reads the unit of work, so `Shared\Infrastructure` depends on the ORM, which the dependency rules already allow.

## Alternatives considered

- **Repositories hand the recorded events to the bus in `save`.** Rejected: every repository repeats it, and one that forgets loses events without an error.
- **Collecting through Doctrine lifecycle events.** Rejected: they fire per written row, so an aggregate that recorded an event without a column change is missed.
- **Publishing domain events after the commit.** Rejected: the handlers that fill the outbox would run outside the transaction, which is exactly what I3 forbids.
- **Letting a nested command join the outer transaction.** Rejected: two aggregates in one transaction.
- **Deferring a nested command until after the commit.** Rejected: it is lost if the process stops in between; the outbox exists for that.
- **Symfony's own `validation` and `doctrine_transaction` middleware, unchanged.** Rejected: they raise Messenger's exceptions, not the shared failure types, and have no place for the guards above.
- **A read-only database role or connection for queries.** Rejected: a second connection departs from B4 and could not see a command's own writes.
