<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

/**
 * An integration event whose constructor refuses a value that its type allows.
 */
final readonly class RefusingEvent
{
    public function __construct(public string $id)
    {
        if ('' === $id) {
            throw new \TypeError('An id is never empty.');
        }
    }
}
