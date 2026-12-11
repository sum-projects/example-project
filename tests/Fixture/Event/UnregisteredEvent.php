<?php declare(strict_types=1);

namespace App\Tests\Fixture\Event;

final readonly class UnregisteredEvent
{
    public function __construct(public string $id)
    {
    }
}
