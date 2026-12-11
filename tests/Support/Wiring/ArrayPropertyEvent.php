<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

final readonly class ArrayPropertyEvent
{
    /**
     * @param list<string> $tags
     */
    public function __construct(public string $id, public array $tags)
    {
    }
}
