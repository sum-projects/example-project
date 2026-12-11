# 0021. Money in one jsonb column

Status: Accepted (2026-12-10)

## Context

`Money` has two parts, an amount and a currency, which suggests an embeddable with two columns. The estimated value of a lead is optional, and Doctrine ORM 3.8 has no nullable embeddable: when every column is `NULL` it still creates the object, here a `Money` with uninitialised properties, where the aggregate expects `null`.

## Decision

`Money` is stored in one column of the type `jsonb`, as `{"amount": 150000, "currency": "EUR"}`, through a custom DBAL type, `MoneyType`, in `Shared\Infrastructure\Persistence\Type`. Every module that stores `Money` uses it, whether the value is optional or not.

The single-value objects of the shared kernel, `Email` and `SalesRepId`, get their types in the same place, with an abstract `IdentifierType` that a module extends for its own identifiers.

`Identifier` becomes `Stringable`. The ORM keys its identity map by the identifier converted to a string, so it cannot hold an aggregate whose identifier is an object without that conversion. The interface is PHP's own, so the domain still depends on nothing (D1).

## Consequences

- `NULL` in the column is `null` in the aggregate, with no listener and no special case in the domain.
- An amount and its currency cannot be stored without each other.
- SQL reads the parts with `->>`, and a read model casts the amount. A sort or a filter by amount needs an expression index, should one ever be wanted.
- The database checks neither part. The value object does when a row is read into an aggregate, so an unknown currency in the column fails there.

## Alternatives considered

- **An embeddable, and a listener that replaces the empty object with `null` after loading.** Rejected by the user: every optional embeddable of every aggregate would need it, and forgetting it fails far from the cause.
- **Two scalar fields in the aggregate.** Rejected: a limit of the ORM would shape the domain.
- **A PostgreSQL composite type.** Rejected: DBAL's schema comparison does not know it, so it would fight the generated migrations.
