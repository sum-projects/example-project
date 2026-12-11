<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\Failure\Failure;

/**
 * Implemented in a module's Infrastructure/Persistence by the module that owns unique indexes
 * which stand for a business rule. A registry is a service like any other; the container finds it
 * by this interface (ADR 0020).
 */
interface UniqueIndexFailures
{
    /**
     * The failure that each unique index stands for, by the name of the index. PostgreSQL does not
     * report the schema of an index, so a name is unique across modules: it starts with the name
     * of its table.
     *
     * @return array<non-empty-string, \Closure(): Failure>
     */
    public function failures(): array;
}
