<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

/**
 * An integration event with a public property that the constructor does not take: written, never read.
 */
final class ExtraPublicPropertyEvent
{
    public string $derived = 'x';

    public function __construct(public readonly string $id)
    {
    }
}
