<?php declare(strict_types=1);

namespace App\Tests\Fixture\Consumer;

use App\Shared\Application\CommandBus;
use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Command\AcknowledgeNote;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * The consumer of the fixture integration event: it reacts with a command of its own.
 */
final readonly class AcknowledgeWrittenNote implements EventHandler
{
    public function __construct(
        private CommandBus $commands,
    ) {
    }

    public function __invoke(NoteWrittenIntegrationEvent $event): void
    {
        if (NoteWrittenIntegrationEvent::FAIL_IN_CONSUMER === $event->text) {
            throw new \RuntimeException('The consumer failed.');
        }

        if (NoteWrittenIntegrationEvent::REJECT_IN_CONSUMER === $event->text) {
            throw new UnrecoverableMessageHandlingException('The consumer refused the message.');
        }

        $this->commands->dispatch(new AcknowledgeNote($event->id));
    }
}
