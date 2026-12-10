<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\MessagingTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * What a consumer does with an event: through the event bus, as if the module's queue had delivered it.
 */
final class ConsumerTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_the_consumer_runs_for_an_event_received_from_its_own_transport(): void
    {
        $id = $this->noteWaitingForTheEvent();

        $this->receive($id, 'tests');

        self::assertTrue($this->note($id)->acknowledged);
    }

    public function test_the_consumer_does_not_run_for_the_same_event_received_from_another_transport(): void
    {
        $id = $this->noteWaitingForTheEvent();

        try {
            $this->receive($id, 'another_module');
            self::fail('A consumed event that no handler hears has to fail.');
        } catch (UnrecoverableMessageHandlingException) {
            // Expected.
        }

        self::assertFalse($this->note($id)->acknowledged);
    }

    public function test_the_consumer_does_not_run_when_the_event_is_published_in_the_process(): void
    {
        $id = $this->noteWaitingForTheEvent();

        $this->connection()->beginTransaction();
        $this->events()->publish(new NoteWrittenIntegrationEvent($id, 'hello'));
        $this->connection()->commit();

        self::assertFalse($this->note($id)->acknowledged);
    }

    private function noteWaitingForTheEvent(): string
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        return $id;
    }

    private function receive(string $id, string $transport): void
    {
        $bus = $this->service('tests.event_bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new Envelope(new NoteWrittenIntegrationEvent($id, 'hello'), [new ReceivedStamp($transport)]));
    }

    private function note(string $id): NoteView
    {
        return $this->queries()->ask(new FindNote($id), NoteView::class);
    }
}
