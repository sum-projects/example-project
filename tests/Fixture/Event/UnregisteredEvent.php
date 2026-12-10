<?php declare(strict_types=1);

namespace App\Tests\Fixture\Event;

/**
 * Neither a domain event nor registered under a name.
 */
final readonly class UnregisteredEvent
{
    public function __construct(public string $id)
    {
    }
}
