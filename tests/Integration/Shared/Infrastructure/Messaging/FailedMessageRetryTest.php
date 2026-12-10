<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Shared\Infrastructure\Messaging\MessageIdStamp;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Sql;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

final class FailedMessageRetryTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_failed_message_that_came_from_the_outbox_is_relayed_when_it_is_retried(): void
    {
        $id = $this->failedFromTheOutbox();

        $this->console('messenger:failed:retry', ['id' => [$id], '--force' => true]);

        $message = $this->broker()->take(self::QUEUE);
        self::assertNotNull($message, 'The retried message never reached the broker.');
        self::assertSame('tests.note_written.v1', $message->routingKey);
        self::assertSame('{"id":"note-1","text":"hello"}', $message->body);
    }

    public function test_the_retried_message_keeps_its_id(): void
    {
        $id = $this->failedFromTheOutbox();

        $this->console('messenger:failed:retry', ['id' => [$id], '--force' => true]);

        $message = $this->broker()->take(self::QUEUE);
        self::assertNotNull($message);
        self::assertSame('0194f3a0-0000-7000-8000-000000000000', $message->headers['id']);
    }

    public function test_the_attempts_of_the_relay_are_not_counted_as_retries_of_the_consumer(): void
    {
        $id = $this->failedFromTheOutbox();

        $this->console('messenger:failed:retry', ['id' => [$id], '--force' => true]);

        $message = $this->broker()->take(self::QUEUE);
        self::assertNotNull($message);
        self::assertArrayNotHasKey('retry-count', $message->headers);
    }

    public function test_a_retried_message_leaves_the_failed_transport(): void
    {
        $id = $this->failedFromTheOutbox();

        $this->console('messenger:failed:retry', ['id' => [$id], '--force' => true]);

        self::assertSame([], $this->failedRows());
    }

    /**
     * Puts a message in the failed transport the way Messenger does when the relay gave up on it.
     */
    private function failedFromTheOutbox(): int
    {
        $failed = $this->service('tests.failed_transport');
        self::assertInstanceOf(SenderInterface::class, $failed);

        $failed->send(new Envelope(new NoteWrittenIntegrationEvent('note-1', 'hello'), [
            new MessageIdStamp('0194f3a0-0000-7000-8000-000000000000'),
            new RedeliveryStamp(3),
            new SentToFailureTransportStamp('outbox'),
            ErrorDetailsStamp::create(new \RuntimeException('The relay failed.')),
        ]));

        $rows = $this->failedRows();
        self::assertCount(1, $rows);

        return Sql::int($this->connection(), 'SELECT id FROM shared.failed_message WHERE id = ?', [$rows[0]['id']]);
    }
}
