<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

/**
 * An integration event that carries an array, which the wire format does not.
 */
final readonly class ArrayPropertyEvent
{
    /**
     * @param list<string> $tags
     */
    public function __construct(public string $id, public array $tags)
    {
    }
}
