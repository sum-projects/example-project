<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\MessagingTestCase;

final class EndToEndTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_command_reaches_the_consumer_through_the_outbox_the_relay_and_the_broker(): void
    {
        $id = $this->uuid();

        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        self::assertFalse($this->note($id)->acknowledged, 'Nothing has left the process yet.');

        $this->consume('outbox', 1);
        self::assertFalse($this->note($id)->acknowledged, 'The relay runs no handler.');

        $this->consume('tests', 1);
        self::assertTrue($this->note($id)->acknowledged, 'The consumer dispatched its command.');
    }

    public function test_the_consumed_message_is_gone_from_the_queue_and_the_outbox(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $this->consume('outbox', 1);
        $this->consume('tests', 1);

        self::assertSame([], $this->outboxRows());
        self::assertSame([], $this->failedRows());
        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    private function note(string $id): NoteView
    {
        return $this->queries()->ask(new FindNote($id), NoteView::class);
    }
}
