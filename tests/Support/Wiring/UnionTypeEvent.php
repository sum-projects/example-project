<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

final readonly class UnionTypeEvent
{
    public function __construct(public string|int $id)
    {
    }
}
