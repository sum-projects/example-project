<?php declare(strict_types=1);

namespace App\Tests\Fixture\Domain;

use App\Shared\Domain\DomainEvent;

final readonly class NoteEdited implements DomainEvent
{
    /** A text that makes the fixture handler of this event fail. */
    public const string FAIL_IN_HANDLER = 'fail-in-handler';

    /** A text that makes the fixture handler of this event dispatch a command. */
    public const string DISPATCH_FROM_HANDLER = 'dispatch-from-handler';

    public function __construct(
        public string $noteId,
        public string $text,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
