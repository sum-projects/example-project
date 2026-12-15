<?php declare(strict_types=1);

namespace App\Tests\Fixture\Domain;

use App\Shared\Domain\DomainEvent;
use DateTimeImmutable;

final readonly class NoteEdited implements DomainEvent
{
    public const string FAIL_IN_HANDLER = 'fail-in-handler';

    public const string DISPATCH_FROM_HANDLER = 'dispatch-from-handler';

    public function __construct(
        public string $noteId,
        public string $text,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
