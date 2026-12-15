<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use LogicException;

final class UnexpectedQueryResult extends LogicException
{
    public static function of(object $query, string $expected, mixed $actual): self
    {
        return new self(\sprintf('The handler of %s returned %s, but the caller asked for %s.', $query::class, get_debug_type($actual), $expected));
    }
}
