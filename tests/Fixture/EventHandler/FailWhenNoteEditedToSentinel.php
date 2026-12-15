<?php declare(strict_types=1);

namespace App\Tests\Fixture\EventHandler;

use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Domain\NoteEdited;
use RuntimeException;

final readonly class FailWhenNoteEditedToSentinel implements EventHandler
{
    public function __invoke(NoteEdited $event): void
    {
        if (NoteEdited::FAIL_IN_HANDLER === $event->text) {
            throw new RuntimeException('A domain event handler failed.');
        }
    }
}
