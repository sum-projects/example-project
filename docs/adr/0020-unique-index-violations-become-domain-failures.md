# 0020. Unique index violations become domain failures

Status: Accepted (2026-12-10)

## Context

No two non-terminal leads share an email address. The domain checks this with a query before the lead is stored, and a partial unique index backs the check. Two captures that run at the same time both pass the check, and the index refuses the second when it is written. The write happens in the command pipeline and not in the repository ([ADR 0011](0011-middleware-that-enforces-the-write-and-read-rules.md)), so no code of the module is in a position to catch the database error. Unhandled, the client would get a 500 for what the API documents as a conflict, 409.

## Decision

A module names the failure that each of its unique indexes stands for:

```php
namespace App\Shared\Infrastructure\Bus;

interface UniqueIndexFailures
{
    /**
     * @return array<non-empty-string, \Closure(): Failure>
     */
    public function failures(): array;
}
```

The key is the name of the index, and the closure builds the failure, normally a named constructor of the same exception that the domain check throws. The class lives in the module's `Infrastructure/Persistence/`. The container finds it by its interface, as it finds an `IntegrationEventMap`.

When a command fails with a unique violation, the transaction middleware rolls back as for any other failure, looks the index up, and throws the registered failure. It does this next to the translation of a lost optimistic lock into `ConcurrentModification`. The name is read from the first line of PostgreSQL's message, the only place where the driver reports it. A violation of an index that nobody registered is rethrown as it is and stays an unexpected error.

The failure does not carry the database error as its previous exception, because PostgreSQL repeats the offending value in it, here an email address.

## Consequences

- The loser of a race gets the same answer as a request that the check refused.
- The index is the guard, and the check exists for the domain's own clarity and for a failure before any write. Nothing is locked.
- The name of an index becomes part of the code. An integration test compares the registered names with the indexes in the database.
- PostgreSQL does not report the schema of the index, so a name must be unique across modules. It starts with the name of its table, and a name registered twice is an error when the command bus is built.

## Alternatives considered

- **An advisory lock on the email, taken by the specification.** Rejected by the user: a check with a hidden side effect, to be repeated for every further uniqueness rule.
- **A flush in the repository, with a `catch`.** Rejected: repositories do not flush, because the pipeline has to collect the events first.
- **Leaving the race as a 500.** Rejected: the data would be safe and the answer wrong.
- **Any unique violation as one generic conflict.** Rejected: it hides a defect, such as an identifier used twice, behind an answer that blames the client.
