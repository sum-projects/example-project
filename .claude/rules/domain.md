---
paths:
  - "src/*/Domain/**"
---

# Domain layer

Digest for these paths. The binding text is `docs/03-architecture.md` ("Domain", "Dependency rules") and `docs/02-domain-model.md`.

- **D1, invariant.** Import only `App\Shared\Domain` and PHP itself (`Shared\Domain` imports only PHP). No Symfony, no Doctrine except its column-mapping attributes (`Doctrine\ORM\Mapping as ORM`: `Entity`, `Table`, `Index`, `UniqueConstraint`, `Id`, `Column`, `Embeddable`, `Embedded`, `Version`; ADR 0036), no other attributes, no other module, and not the module's own `Application`, `Contracts` or `Infrastructure`.
- Use the words of the ubiquitous language in `docs/02-domain-model.md`. A new concept is added there first.
- **D2.** `final` classes, `final readonly` value objects, enums for closed sets, named constructors, no setters. State changes only through methods that express business intent and guard the invariants. `make stan` requires `readonly` on every class in `Domain`, `Application` and `Contracts` except an aggregate and an exception (`InnerLayerClassesAreReadonlyRule`, ADR 0035).
- **D3.** Small aggregates; another aggregate is referenced by its identifier.
- **D4.** The identifier is a value object (UUID v7) that exists before persistence. `SalesRepId` is no aggregate's identifier: the identity provider issues it, so it accepts any RFC 9562 UUID (ADR 0034).
- **D5.** "Now" comes from the `Clock` port, never from `new DateTimeImmutable()`. Aggregates carry a version for optimistic locking.
- **D6.** An aggregate extends `App\Shared\Domain\AggregateRoot`. A state change records a domain event with `record()`, after the change; a no-op records none. The aggregate never publishes: the command pipeline calls `releaseEvents()`.
- A domain event is a `final readonly` class that implements `DomainEvent`, is made of value objects, and exposes `occurredAt` as a public property taken from the `Clock` the aggregate's method received.
- A broken rule throws a specific exception with a named constructor. It extends `NotFound`, `Conflict` or `InvalidValue` from `App\Shared\Domain\Failure` and passes its stable code, lower-case words joined by hyphens (`lead-not-qualified`), to the protected constructor.
- Every invariant and transition has a unit test for the allowed path and for each rejected path, in `tests/Unit/<Module>/Domain`, without the kernel and without mocks.
- Persistence mapping is attributes on the aggregate and its embeddables: a new or changed persisted property carries its `#[ORM\Column]` in the same task. Column types are named by string, never by a DBAL constant.
