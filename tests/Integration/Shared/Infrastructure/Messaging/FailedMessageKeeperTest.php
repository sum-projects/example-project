<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Sql;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

final class FailedMessageKeeperTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_message_that_still_cannot_be_decoded_stays_in_the_failed_transport_as_one_row(): void
    {
        $this->broker()->publish('tests.note_written.v1', '{"id":"x"}', ['type' => 'tests.note_written.v1']);
        $this->consume('tests', 1);
        $before = $this->onlyFailedEnvelope();

        $this->retryTheFailedMessage();

        $after = $this->onlyFailedEnvelope();
        self::assertSame($before->getMessage()::class, $after->getMessage()::class);
        self::assertSame($this->errorOf($before), $this->errorOf($after));
    }

    public function test_the_raw_body_and_the_headers_of_an_undecodable_message_are_still_in_the_row_after_a_retry_that_fails_again(): void
    {
        $this->broker()->publish('tests.note_written.v1', '{"id":"raw-marker-4711"}', ['type' => 'tests.note_written.v1', 'x-origin' => 'header-marker-4711']);
        $this->consume('tests', 1);

        $this->retryTheFailedMessage();

        $rows = $this->failedRows();
        self::assertCount(1, $rows);
        self::assertStringContainsString('raw-marker-4711', Sql::text($rows[0], 'body'));
        self::assertStringContainsString('header-marker-4711', Sql::text($rows[0], 'body'));
    }

    public function test_a_message_whose_handler_still_throws_stays_in_the_failed_transport_as_one_row(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, NoteWrittenIntegrationEvent::FAIL_IN_CONSUMER));
        $this->consume('outbox', 1);
        $this->consume('tests', 4, 30);
        $before = $this->onlyFailedEnvelope();

        $this->retryTheFailedMessage();

        $after = $this->onlyFailedEnvelope();
        self::assertEquals($before->getMessage(), $after->getMessage());
        self::assertEquals(new NoteWrittenIntegrationEvent($id, NoteWrittenIntegrationEvent::FAIL_IN_CONSUMER), $after->getMessage());
        self::assertSame('The consumer failed.', $this->errorOf($after));
    }

    public function test_a_message_that_succeeds_on_retry_leaves_no_row_and_is_handled_once(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        $this->failedFor(new NoteWrittenIntegrationEvent($id, 'hello'), 'tests');

        $this->retryTheFailedMessage();

        self::assertSame([], $this->failedRows());
        self::assertTrue($this->queries()->ask(new FindNote($id), NoteView::class)->acknowledged);
        self::assertSame(['acknowledged:'.$id], array_values(array_filter(
            FixtureSchema::audit($this->connection()),
            static fn (string $entry): bool => str_starts_with($entry, 'acknowledged:'),
        )));
    }

    private function failedFor(NoteWrittenIntegrationEvent $event, string $transport): void
    {
        $failed = $this->service('tests.failed_transport');
        self::assertInstanceOf(SenderInterface::class, $failed);

        $failed->send(new Envelope($event, [
            new RedeliveryStamp(3),
            new SentToFailureTransportStamp($transport),
            ErrorDetailsStamp::create(new RuntimeException('It failed before.')),
        ]));
    }

    private function retryTheFailedMessage(): void
    {
        $rows = $this->failedRows();
        self::assertCount(1, $rows);

        $this->console('messenger:failed:retry', ['id' => [Sql::int($this->connection(), 'SELECT id FROM shared.failed_message WHERE id = ?', [$rows[0]['id']])], '--force' => true]);
    }

    private function onlyFailedEnvelope(): Envelope
    {
        $rows = $this->failedRows();
        self::assertCount(1, $rows);

        $envelope = unserialize(stripcslashes(Sql::text($rows[0], 'body')));
        self::assertInstanceOf(Envelope::class, $envelope);

        return $envelope;
    }

    private function errorOf(Envelope $envelope): string
    {
        return $envelope->last(ErrorDetailsStamp::class)?->getExceptionMessage() ?? '';
    }
}
