# 0018. Only Infrastructure names the clients of the backing services

Status: Accepted (2026-11-15). Tightens the dependency rules under L2, an Invariant, with the user's approval of 2026-11-15.

## Context

The dependency rules keep persistence in `Infrastructure` by fencing one library: `Infrastructure\Acl`, `UserInterface`, `Delivery` and `Shared\UserInterface` may use "vendor libraries except Doctrine". With milestone M1b the application has more clients of services that hold its state or carry its messages: the Elasticsearch client, `ext-redis`, `ext-amqp`, and Messenger with its transports ([ADR 0012](0012-rabbitmq-behind-the-outbox.md), [ADR 0014](0014-redis-and-elasticsearch-ahead-of-need.md)). None of them was fenced. A controller could name the Elasticsearch client and read an index itself.

Two gaps were wider than that:

- Deptrac counts the classes of a PHP extension as PHP itself, and PHP's classes are available everywhere. `Redis`, `AMQPConnection` and `PDO` therefore belonged to no layer, and even `Domain` could name them without a finding.
- Application code reaches the buses only through the interfaces in `Shared\Application` ([ADR 0010](0010-bus-contracts-and-shared-failure-types.md)). An entry point that names Messenger's own bus goes around the adapters: it sees Messenger's wrapper instead of the failure, it lands on the default bus, which is `event.bus`, and it can attach a stamp that sends any object to the outbox past the guards of [ADR 0011](0011-middleware-that-enforces-the-write-and-read-rules.md).

The quality standards listed the fence as a gap waiting for the user, because it changes the dependency table that L2 refers to.

## Decision

The dependency rules speak of **backing-service clients** where they spoke of Doctrine. A backing-service client is a class through which code talks to a service that stores the application's state or carries its messages:

| Service | Fenced |
| --- | --- |
| PostgreSQL | The `Doctrine\` namespace and Symfony's Doctrine bridge, `Symfony\Bridge\Doctrine\`, as before; `PDO`, `PDOStatement`, `PDOException`, `PDORow`, the `Pdo\` namespace; Symfony's `PdoAdapter`, `DoctrineDbalAdapter` and `PdoSessionHandler` |
| Elasticsearch | The `Elastic\` namespace: the client and its transport; Monolog's and its Symfony bridge's handlers that write to Elasticsearch |
| Redis | The classes of `ext-redis`: `Redis`, `RedisArray`, `RedisCluster`, `RedisSentinel`, `RedisException`, `RedisClusterException`; and every class of a Symfony component whose name starts with `Redis`, such as the cache adapters and their proxies; Monolog's Redis handlers; Symfony's cache `AbstractAdapter`, whose `createConnection()` hands out a client |
| RabbitMQ | The classes of `ext-amqp`: every class in the global namespace whose name starts with `AMQP`; Monolog's `AmqpHandler` |
| The buses and their transports | The `Symfony\Component\Messenger\` namespace as a whole, its transport bridges included |

Who may name them:

| May | May not |
| --- | --- |
| A module's `Infrastructure` outside `Acl/`; `Shared\Infrastructure` | `Contracts`, `Domain`, `Application`, `Infrastructure\Acl`, `UserInterface`, `Delivery`, `Shared\Domain`, `Shared\Application`, `Shared\UserInterface` |

These are the layers that may and may not name Doctrine today; the fence only grows.

What stays outside the fence: abstractions that hide a client. The PSR and Symfony cache contracts, the logger and an HTTP client remain available to every layer that may use vendor code. The buses are reached through `CommandBus`, `QueryBus` and `EventBus`.

A package or extension that brings a new client of a backing service is added to the list in the change that installs it.

Deptrac enforces the fence: the fenced classes form layers of their own beside `Doctrine`, claimed by name, so that an extension's classes are fenced whether or not Deptrac regards them as part of PHP.

## Consequences

- A technical entry point that needs a backing service goes through a class in `Infrastructure`. The health endpoint already does. The command `shared:messaging:setup` in `Shared\UserInterface` holds no Messenger or AMQP type: it calls a service in `Shared\Infrastructure\Messaging` that declares the topology.
- "PHP itself" no longer includes the client classes of an extension. `Domain`, `Application` and `Contracts` could never use a vendor library; now they cannot use `PDO`, `Redis` or an `AMQP` class either.
- A channel can still cache a response, through the cache contracts. It cannot choose or configure the store behind them.
- A module's `Infrastructure` may still name Messenger, for instance for a retry strategy of its own transport. Dispatching past the bus interfaces from there is caught by review, not by the fence.
- The list has to be kept. A client that is installed and not listed is fenced by nothing; the review of a change that adds a dependency checks for it.
- An adapter in `Infrastructure\Acl` stays free of every client, which is what keeps a facade call from touching storage on the caller's side.

## Alternatives considered

- **Leave it to review.** The state before this record. Set aside by the user's decision: the boundary is structural, and a structural rule belongs to a tool (B5).
- **Fence the transports only and leave the rest of Messenger open.** Rejected: the transports are not what an entry point would reach for. The message bus is, and it is the way around the guards.
- **Messenger for `Shared\Infrastructure` alone.** Not chosen: stricter than Doctrine's fence, which the user approved as the model, and a module's transport may need a Messenger type. It can be tightened when a case shows the need.
- **Fence the cache contracts as well.** Rejected: caching what it serves is a channel's own concern, and the contract hides the store.
- **Fence HTTP clients.** Rejected: an HTTP client is not a client of a backing service. The fence is about where the application's state is kept and its messages are carried, not about every outgoing call.
- **One rule in the code review checklist per client.** Rejected: it grows with every package and checks nothing.
