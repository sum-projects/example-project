<?php declare(strict_types=1);

namespace App\Tests\Fixture\Domain;

use App\Shared\Domain\DomainEvent;
use DateTimeImmutable;

final readonly class NoteWritten implements DomainEvent
{
    public function __construct(
        public string $noteId,
        public string $text,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
