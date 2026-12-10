# 0012. RabbitMQ behind the outbox, with a relay and module-owned queues

Status: Accepted (2026-11-15). Refines [0003](0003-transactional-outbox-for-integration-events.md): the outbox stays; what reads it and how consumers receive events changes.

## Context

[ADR 0003](0003-transactional-outbox-for-integration-events.md) let one worker consume the outbox table and call the subscribing modules' handlers directly, and rejected "a message broker from the start" as infrastructure the outbox would still be needed in front of. It also noted that a broker could replace the transport later without touching module code.

On 2026-11-14 the user decided to add that broker now, ahead of the first consumer: RabbitMQ behind the outbox, a relay that moves events from the outbox to an exchange, and consumers that read from queues, one per consuming module, declared by that module. The outbox and I3 stay as they are. The roadmap's statement that the outbox is never built speculatively no longer holds and is replaced there.

Open were the topology, the relay's guarantee, how a module's handlers are tied to its queue, what fails where, and how all of it behaves in tests.

## Decision

**Outbox.** A Messenger Doctrine transport named `outbox` on the application's connection, in the table `shared.outbox`. The table is created by a migration owned by `Shared`; the transport never creates or alters it. `EventBus::publish` sends every integration event there, and only inside an open transaction ([ADR 0011](0011-middleware-that-enforces-the-write-and-read-rules.md)).

**Relay.** A worker process consumes `outbox`. A middleware on `event.bus` takes every message that was received from `outbox`, publishes it to the exchange, and stops: no handler runs. The publication waits for the broker's confirmation, and only then is the row removed from the outbox. While the broker cannot be reached the relay retries without limit, with a growing pause of at most one minute. Any other error is retried three times and then moved to the failure transport.

**Topology.** One durable topic exchange, `crm.events`. The routing key of an event is its stable name ([ADR 0013](0013-wire-format-of-integration-events.md)). A consuming module has one durable queue, `crm.<module>`, bound to the exact names of the events it handles. The module declares that queue and its bindings in its own `config/packages/messenger.yaml`, as a transport named after the module in snake case. `Shared` declares the exchange and the delay exchange `crm.delays`. There is no dead-letter exchange.

**Handlers.** A handler of an integration event hears its own module's transport and nothing else. The wiring derives this when the container is built: an `EventHandler` whose message is not a `DomainEvent` is bound to the transport named after the second segment of its namespace. A module writes no handler configuration.

**Declaration.** The console command `shared:messaging:setup` declares the exchanges and every queue and binding configured in the application. The relay runs it before it starts, so a queue exists before the first event that should reach it is published.

**Failures.** A consumer that throws is retried three times with exponential backoff, on its own queue only. After that the message goes to the failure transport `failed`, a Doctrine transport in `shared.failed_message`, with the error attached, where it is inspected and retried with Messenger's `messenger:failed:*` commands. A message the application cannot even decode goes there as well, without a retry. `failed` is the only place for messages that were given up.

**Guarantee.** Delivery is at-least-once from the commit to the handler. The relay can publish an event twice, the broker can deliver it twice, and a retry can overtake a later event. Duplicates and order are the consumers' concern, as I4 already demands.

**Worker processes.** `relay` exists from this change. `worker`, which consumes the modules' queues, is added with the first consuming module, because a worker without a queue cannot start. A worker ends itself after a time or memory limit, and both are started again whenever they exit.

**Tests.** The `test` environment uses the same transports as every other: the real outbox in the test database and the real broker in a virtual host of its own. No worker runs by itself; a test that needs the asynchronous leg runs the relay or a consumer in-process, for a bounded number of messages.

**Rule.** `docs/03-architecture.md` gains I6, a Default: integration events leave the outbox through the relay to the broker, and a consuming module reads them from its own queue, which it declares in its own `config/`.

## Consequences

- An event is still published if and only if the state change committed. A broker outage delays delivery and fails no request: events wait in the outbox.
- Each consuming module fails, retries and falls behind on its own. One module's poison message does not block another's queue.
- An event that no queue is bound to is dropped by the exchange. A module that starts to subscribe later does not receive older events.
- Two more moving parts to run and watch: the broker and the relay. The depth of the outbox and of each queue are the signals to monitor ([ADR 0016](0016-observability-with-opentelemetry.md)).
- A module's slice of Messenger configuration now declares its queue. Nothing routes messages by class: the event bus sends integration events to the outbox itself.
- The relay and the broker exist before any module publishes or consumes. Until then they are exercised only by tests, through fixtures.
- Tests prove atomicity against the real outbox. A test that runs the asynchronous leg needs the broker, which the default stack always starts.
- [ADR 0008](0008-module-owned-schema-migrations-and-configuration.md) left open whether a Messenger table can live in a schema of `Shared`. It can: the transport works with a schema-qualified table, `LISTEN`/`NOTIFY` included, so B4 holds.

## Alternatives considered

- **Consumers on the outbox table, no broker ([ADR 0003](0003-transactional-outbox-for-integration-events.md) as it was).** The simplest, and enough for this scope. Set aside by the user's decision: the project is a showcase, and a broker gives each module its own queue, retries and failure isolation.
- **Publishing to the broker after the commit, without an outbox.** Rejected, as in ADR 0003: events are lost between commit and publish.
- **A hand-written outbox table and relay command instead of a Messenger transport.** Rejected: full control over batching and format, but it gives up Messenger's retry, failure transport and worker handling for code the project would have to own.
- **A fourth Messenger bus for the relay.** Rejected: a message retried from the failure transport is dispatched on the default bus and would be dropped there without an error. On `event.bus` the relay sees it wherever it comes from.
- **One queue for all consumers.** Rejected: one failing handler holds up every module.
- **One queue per handler.** Not needed yet: finer isolation for more queues. A module can split its queue later without a change for anyone else.
- **An explicit transport on every handler in the module's `services.yaml`.** Rejected: a forgotten entry makes the handler hear every module's queue, and idempotency would hide it.
- **Change data capture from the write-ahead log.** Rejected: more infrastructure than a polling relay, for latency this project does not need.
- **In-memory transports in tests.** Rejected: an in-memory outbox keeps the event of a command that rolled back, so it cannot show I3.
- **A dead-letter exchange on the broker beside `failed`.** Built first and removed by the user's decision. Messenger stores a message it gives up in the failure transport and then rejects it on the queue, so with a dead-letter exchange every such message ended up in both places, and retrying it from each would handle it twice. `failed` keeps the error and has commands to inspect and retry.
- **Messenger's default handling of a redelivered message** (`RejectRedeliveredMessageMiddleware`). Removed from `event.bus`: it rejects the message before a copy is stored, and without a dead-letter exchange an outage at that moment would lose the event. A redelivered message is handled again instead, which I4 allows for. The price is that a message that ends the worker every time blocks its queue until someone looks.
