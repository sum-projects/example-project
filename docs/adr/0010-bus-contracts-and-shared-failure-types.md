# 0010. Bus contracts and shared failure types

Status: Accepted (2026-11-15)

## Context

[ADR 0002](0002-cqrs-on-symfony-messenger.md) put three buses behind interfaces owned by `Shared\Application`, and [ADR 0009](0009-vendor-free-application-and-contracts.md) lets a handler join its bus through a marker interface. Neither fixed a signature. Two constraints shape them:

- `Contracts` may not name a type from `Shared` (C2 and the dependency rules). A command or a query therefore cannot implement a shared interface, and a query cannot announce its result through a generic `Query<TResult>`.
- PHPStan runs at level max without a baseline. A query bus that returns `mixed` would need a check at every call.

Failures need the same care. The delivery layer maps a failure to a response without naming a module's exception, and the bus itself raises failures that belong to no module: a command that fails validation, a write that lost a race.

## Decision

**Buses**, in `App\Shared\Application`:

```php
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

A message is a plain object. The caller of `ask` names the class of the result it expects, and the bus fails with a `LogicException` when the handler returned anything else. Every query result is therefore one `readonly` DTO; a list is a DTO that carries its items.

`EventBus::publish` takes a domain event or an integration event and nothing else. A domain event goes to its handlers synchronously; an integration event goes to the outbox ([ADR 0011](0011-middleware-that-enforces-the-write-and-read-rules.md), [ADR 0012](0012-rabbitmq-behind-the-outbox.md)).

**Handler markers**, in the same namespace: `CommandHandler`, `QueryHandler` and `EventHandler` are empty interfaces. A handler is invokable and takes its message as the only argument. When the container is built, every service that implements a marker is registered for that marker's bus. This is declared once for the application; a module's `config/` says nothing about buses.

**The adapters** over Messenger rethrow the exception the handler threw, not Messenger's wrapper around it, so a caller sees the failure itself.

**Failure types.** The categories are abstract classes in `App\Shared\Domain\Failure`:

| Type | Meaning | Status in the `Api` channel |
| --- | --- | --- |
| `Failure` | Base of all; extends `RuntimeException` and carries `failureCode` | |
| `NotFound` | The thing that was addressed does not exist | 404 |
| `Conflict` | The operation is not allowed in the current state, breaks a uniqueness rule, or lost a race | 409 |
| `InvalidValue` | A value that was given breaks a rule | 422 |

`failureCode` is a public read-only string: lower-case words joined by hyphens (`lead-not-qualified`), stable, checked when the failure is built. The constructor is protected, so a failure is created through a named constructor of the concrete class. Every domain exception extends one of the three categories. An exception that is not a `Failure` is an unexpected error, a 500 in the `Api` channel.

Two concrete failures are raised by the buses and live in `App\Shared\Application\Failure`:

| Type | Is a | Code | Raised when |
| --- | --- | --- | --- |
| `ValidationFailed` | `InvalidValue` | `validation-failed` | A command or query breaks a constraint declared on it. Carries `violations`, a non-empty list of `Violation` (`property`, `message`) |
| `ConcurrentModification` | `Conflict` | `concurrent-modification` | The optimistic lock of an aggregate fails when the command's changes are written |

## Consequences

- `Contracts` stays free of `Shared`, and a call to the query bus is typed for PHPStan, for an IDE and for a test double alike, with nothing but a generic signature.
- The result class is written twice, on the handler and at the call. A mismatch is caught when the query runs, not by static analysis; the functional test of each use case covers it.
- A query cannot return a scalar, `null` or a bare array. "Not found" is a `NotFound` failure.
- A channel maps three categories and one special case, and knows no module. The status belongs to the channel, not to the failure: another channel may map the same categories differently.
- `Shared\Application` gains its first classes with behaviour, two exceptions and one DTO. They hold no business rule.

## Alternatives considered

- **A generic `Query<TResult>` interface that queries implement.** Rejected: a query in `Contracts` would name a type from `Shared`, which breaks C2 and the dependency rules, both Invariants.
- **Inferring the result with the PHPStan Symfony extension (`handleTraitWrappers`).** Rejected: the type would exist only for one analyser, read from a compiled container; an IDE and a test double would see `mixed`, and nothing would check it at run time.
- **Returning `mixed` and asserting at the call.** Rejected: the same check repeated in every entry point.
- **Failure categories as interfaces.** Rejected: the code and the guarded constructor would have to be repeated in every exception.
- **An HTTP status inside the failure.** Rejected: it puts a channel's vocabulary into the domain.
- **`Exception::getCode()` for the code.** Rejected: it is an integer.
