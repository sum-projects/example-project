<?php declare(strict_types=1);

namespace App\Tests\Fixture\Domain;

use App\Shared\Domain\DomainEvent;
use DateTimeImmutable;

final readonly class NoteDiscarded implements DomainEvent
{
    public function __construct(
        public string $noteId,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
