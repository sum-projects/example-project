<?php declare(strict_types=1);

namespace App\Tests\Fixture\EventHandler;

use App\Shared\Application\EventBus;
use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Domain\NoteWritten;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;

/**
 * Turns the domain event into the integration event the other modules hear.
 */
final readonly class PublishNoteWritten implements EventHandler
{
    public function __construct(
        private EventBus $events,
    ) {
    }

    public function __invoke(NoteWritten $event): void
    {
        $this->events->publish(new NoteWrittenIntegrationEvent($event->noteId, $event->text));
    }
}
