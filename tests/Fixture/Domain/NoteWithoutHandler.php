<?php declare(strict_types=1);

namespace App\Tests\Fixture\Domain;

use App\Shared\Domain\DomainEvent;

/**
 * A domain event that nothing listens to.
 */
final readonly class NoteWithoutHandler implements DomainEvent
{
    public function __construct(public \DateTimeImmutable $occurredAt)
    {
    }
}
