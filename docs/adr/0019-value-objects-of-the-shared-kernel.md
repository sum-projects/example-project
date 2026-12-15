# 0019. Value objects of the shared kernel

Status: Accepted (2026-12-10). Replaced in part by [0034](0034-stateless-authentication-with-an-oidc-resource-server.md): `SalesRepId` accepts any RFC 9562 UUID; every other identifier still accepts only a UUID v7.

## Context

The domain model lists an identifier base class, `Email`, `Money`, `SalesRepId` and `Clock` for the shared kernel and leaves open how strict they are: which currencies exist, whether an amount may be negative, which addresses count as valid. Every module inherits the answers. `Shared\Domain` may use nothing but PHP itself, so a library cannot give them.

## Decision

- **Currency** is an enum, `Currency`, of the active ISO 4217 codes. Funds, units of account, precious metals, the testing code and "no currency" are left out. A code is upper case and is not normalised.
- **Money** is an integer amount in minor units, of any sign, with addition, subtraction, comparison and equality. Two currencies in one operation are a `CurrencyMismatch`; for equality they are simply not equal. Whether a value has to be positive is an invariant of the aggregate that holds it.
- **Email** accepts what PHP's `FILTER_VALIDATE_EMAIL` accepts, which is ASCII only, after trimming surrounding whitespace and lowering the case of the whole address. A quoted local part, which the filter would accept, is refused.
- **Identifiers** extend `Identifier`, accept only a UUID v7, in either case, and keep it in lower case. Two identifiers are equal only when their class is the same too. The base class does not generate: identifiers come from the entry point ([ADR 0005](0005-application-generated-uuid-v7.md)).
- **Clock** returns the time in UTC. Its implementation, `SymfonyClock`, wraps Symfony Clock, which becomes a direct dependency.

A value that breaks one of these rules is a concrete `InvalidValue` in `Shared\Domain\Failure`, with a code of its own.

## Consequences

- An invented or withdrawn currency cannot enter the model. The list has to be updated when ISO 4217 changes, and a withdrawn code that is already stored needs a decision before its case is removed.
- `Money` has arithmetic before any module uses it. It was in the domain model from the start, and the user chose to keep it there.
- A sum beyond the integer range fails with a `TypeError`; it never turns into a float.
- Case and surrounding whitespace do not make two addresses different, so the uniqueness of a lead's email is checked by comparing values. Nor do quotes: `"ada"@example.com`, which names the same mailbox as `ada@example.com`, is refused.
- An address with a character outside ASCII is refused. An internationalised domain is accepted only in its Punycode form.
- An address is personal data, so `InvalidEmail` does not repeat it in its message.

## Alternatives considered

- **An enum of the few currencies the team sells in.** Rejected: that would be a new business rule, which the product does not have.
- **Any three upper-case letters as a currency.** Rejected: it accepts codes that do not exist.
- **Only the operations that `Lead` and `Deal` need.** Rejected by the user in favour of the documented scope.
- **`Money` that refuses a negative amount.** Rejected: a difference or a correction is a legitimate amount, and the aggregates state their own bounds.
- **Unicode in the local part of an address.** Rejected: it needs Unicode case folding and normalisation before two addresses can be compared.
- **Removing the quotes instead of refusing them.** Rejected: quotes can also carry characters that are not allowed without them, so this needs a parser for addresses that hardly anyone has.
- **A native `DateTimeImmutable` in the clock.** Rejected: Symfony Clock lets an integration test stop the time without replacing a service.
