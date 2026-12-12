# 0031. Module-private messages through the outbox

Status: Accepted (2026-12-12). Adds I8.

## Context

The outbox carries integration events, the published language between modules ([ADR 0003](0003-transactional-outbox-for-integration-events.md), [ADR 0012](0012-rabbitmq-behind-the-outbox.md), [ADR 0013](0013-wire-format-of-integration-events.md)). It is also the only way the application has to act after a commit without losing the action and without acting on a change that rolled back ([ADR 0011](0011-middleware-that-enforces-the-write-and-read-rules.md)).

The projection of deals into Elasticsearch ([ADR 0030](0030-deals-list-from-an-elasticsearch-projection.md)) needs exactly that, and only for `Sales` itself. Publishing an integration event for it would put an internal mechanism into `Contracts`: a class other modules may handle, and a name that can never change or disappear (I7). No other module needs the fact, and `Sales` has no facade through which a thin "deal changed" event could be followed up. The machinery of the outbox, though, asks nothing of a message's audience: the registry maps a name to a class wherever the class lives, the serializer writes any flat class, and the handler wiring binds a handler of a message that is not a domain event to the transport of its own module.

## Decision

A module may send a message to itself through the outbox: a **module-private message**.

- It is a `final readonly` class in the module's `Application` layer, in the directory of the purpose it serves (`Sales/Application/Projection/DealProjectionDue`), never in `Contracts`. Its shape is that of an integration event: public promoted constructor parameters of scalar types and nothing else, which the cache warmup checks.
- Its name follows the convention of integration events, `<module>.<message>.v<version>` (`sales.deal_projection_due.v1`), and is registered in the module's `IntegrationEventMap` in `Infrastructure/Messaging/`. Once registered the name never changes and never disappears, because a message under it may wait in the outbox, on the broker or in `failed`. A different payload is a new class and a new name.
- It is published by a handler of the module's own domain event through `EventBus::publish`, inside the command's transaction, under the same guards as an integration event: no transaction, no registered name, no message.
- The relay publishes it to `crm.events` like any event. The module binds its exact name to its own queue, and its handlers in `Application/EventHandler/` receive it from there.
- No other module may handle it or bind it. Deptrac already stops another module from naming a class in this module's `Application`; the cache warmup also fails when a module's transport binds the name of another module's private message, that is a registered class outside that module's `Contracts\Event`.
- Its handlers are idempotent and tolerate any order (I4 applies as to every consumer).

`docs/03-architecture.md` gains I8, a Default, and the table of the kinds of message gains a third column. The integration-event rules (I3, I6, I7) keep their wording; I8 says that a private message is published, carried and named by them.

## Consequences

- An action after the commit is as reliable for a module's internal needs as for other modules: stored with the change, delivered at least once, retried, parked in `failed`.
- `Contracts` stays the public API. A module can introduce, version and retire a private message without any other module being able to notice.
- The name is visible on the exchange: anything with access to the broker can bind a queue to it. That is not a contract, and the documentation lists private names apart from the published language.
- `ContractEventNamesTest` checks every registered name, private ones included, against its list of names published so far, so a private name is as permanent as a public one.
- One more message per change passes through the outbox, the relay and the module's queue.
- `IntegrationEventMap` and its registry keep their names, although they now also hold private messages. Renaming them would touch every module for no change in behaviour.

## Alternatives considered

- **A public integration event in `Contracts\Event`, consumed by the module itself.** Rejected by the user: no new concept, but a permanent public name and schema for a need no other module has, against C3's reasoning for commands and queries.
- **A second transactional transport for private messages** (a table per module, read by the worker directly). Rejected: a second outbox, its migration and its own wiring, and the handler wiring binds a module's handlers to one transport.
- **Dispatching after the commit.** Rejected, as in ADR 0011: lost if the process stops in between.
- **A table of pending work polled by the module.** Rejected: a scheduler and a polling loop for what the outbox and the relay already do.
- **A private exchange that keeps private names off `crm.events`.** Rejected: a second exchange, its declaration and the relay's routing for a visibility the broker's access control is the proper place for.
