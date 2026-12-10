# 0013. Wire format and stable names of integration events

Status: Accepted (2026-11-15)

## Context

With a broker between the modules ([ADR 0012](0012-rabbitmq-behind-the-outbox.md)), an integration event exists outside PHP memory: as a row in the outbox and as a message on an exchange. The point of a broker is that something other than this application can read from it, and that a module can later leave the monolith without its subscribers noticing. Messenger's default serialization puts PHP class names and serialized PHP objects on the wire.

An integration event is versioned by its class name (`LeadConvertedV1`), and `Contracts` may name nothing from `Shared`, so the event class cannot carry a shared attribute or interface that declares its name.

## Decision

**Name.** Every integration event has a stable name, `<module>.<event>.v<version>`, each segment in lower-case snake case: `LeadConvertedV1` of `Leads` is `leads.lead_converted.v1`. The name follows from the class name by this convention when the event is introduced, and from then on it is fixed: renaming or moving the class does not change it. A new version is a new class and a new name.

The publishing module registers its names in an implementation of `IntegrationEventMap` in its `Infrastructure/Messaging/`, a map from name to class. The application builds one registry from all maps and refuses to start on a malformed or duplicate name. An event that is published without a registered name is rejected before anything is stored.

**Message.** In the outbox and on the broker alike:

| Part | Content |
| --- | --- |
| Routing key | The name |
| Body | One JSON object, UTF-8: the event's properties under their own names, scalars and `null` only |
| Header `type` | The name |
| Header `id` | A UUID v7 given when the event is published; the same on every redelivery |
| Headers `traceparent`, `tracestate` | W3C Trace Context of the hop that sent the message |
| Header `retry-count` | Present only on a redelivery after a failed attempt |
| AMQP properties | `content_type` `application/json` and persistent delivery; `message_id` and `type` repeat the headers for tools that read AMQP properties, and `app_id` is `crm` |

Nothing on the wire names a PHP class.

**Event classes.** The public properties of an event are exactly its promoted constructor parameters, each a `string`, `int`, `float` or `bool`, nullable or not; a `float` is finite. Anything else would be written and could not be read back, so it fails the cache warmup.

**Reading.** The `type` header selects the class. Properties the class does not know are ignored; a missing or ill-typed property, a body that is not a JSON object and an unknown `type` and a header that is not a string are decoding failures, and the message goes to the failure transport `failed` without a retry.

**Scope.** The format applies to the outbox, the exchange and the modules' queues. The failure transport is internal and keeps Messenger's own serialization, because it must preserve everything Messenger knows about a failed message.

**Rule.** `docs/03-architecture.md` gains I7, a Default: on the wire an integration event is a JSON body under a stable name with plain headers, and names no PHP class.

## Consequences

- Any AMQP client can subscribe, and a row of the outbox can be read with SQL.
- A module that is extracted keeps publishing under the same names; its subscribers do not change.
- The name exists in two places, the map and the documentation of the event. The registry guards the map; the table of integration events in the domain model lists the names.
- A consumer tolerates added properties, so a compatible addition does not need a new version. Removing or retyping a property does.
- The project owns a serializer. It is small because events are flat by rule, and it has to be extended if an event ever carries a list.
- `id` identifies a message, not a business fact. Consumers stay idempotent through the identifiers the event carries (I4), not through `id`.

## Alternatives considered

- **Messenger's PHP serializer.** Rejected: unreadable outside PHP, and it ties every consumer to the publisher's classes.
- **Messenger's Symfony Serializer format.** Rejected: the body is JSON, but the type is a class name and every stamp travels as a header named after a PHP class.
- **The name as a constant on the event class.** Rejected: it keeps the name beside the schema, but nothing types the convention, and finding the class for a name would need a scan of every module's `Contracts`.
- **Deriving the name from the class at run time.** Rejected: a renamed class or module would silently change the wire.
- **A CloudEvents envelope.** Not now: a standard set of attributes, but there is no binding for this AMQP version, so it would be a hand-written mapping. Its attributes can be added as headers later without changing a body.
- **A schema registry with Avro or Protobuf.** Rejected: out of proportion for one event and one deployable.
