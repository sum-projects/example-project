<?php declare(strict_types=1);

namespace App\Tests\Fixture\EventHandler;

use App\Shared\Application\CommandBus;
use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Command\AcknowledgeNote;
use App\Tests\Fixture\Domain\NoteEdited;

/**
 * Breaks Q3: a command inside the handler of a domain event.
 */
final readonly class DispatchCommandWhenNoteEditedToSentinel implements EventHandler
{
    public function __construct(
        private CommandBus $commands,
    ) {
    }

    public function __invoke(NoteEdited $event): void
    {
        if (NoteEdited::DISPATCH_FROM_HANDLER === $event->text) {
            $this->commands->dispatch(new AcknowledgeNote($event->noteId));
        }
    }
}
