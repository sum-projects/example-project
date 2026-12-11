<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Event\NoteStatsPublished;
use App\Tests\Support\MessagingTestCase;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;

final class UnhandledConsumedEventTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_consumed_event_that_no_handler_listens_to_ends_as_one_row_in_the_failed_transport(): void
    {
        $this->broker()->publish('tests.note_stats.v1', '{"id":"n","count":1,"ratio":0.5,"flag":true,"comment":null}', ['type' => 'tests.note_stats.v1']);

        $this->consume('tests', 1, 20);

        $rows = $this->failedRows();
        self::assertCount(1, $rows);
        self::assertStringContainsString('No handler of '.NoteStatsPublished::class.' listens to the transport', $this->envelopeOf($rows[0])->last(ErrorDetailsStamp::class)?->getExceptionMessage() ?? '');
        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    public function test_the_failure_is_not_retried(): void
    {
        $this->broker()->publish('tests.note_stats.v1', '{"id":"n","count":1,"ratio":0.5,"flag":true,"comment":null}', ['type' => 'tests.note_stats.v1']);

        $this->consume('tests', 1, 20);

        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
        self::assertCount(1, $this->failedRows());
    }

    public function test_an_event_published_in_the_process_without_a_handler_throws_nothing(): void
    {
        $this->connection()->beginTransaction();
        $this->events()->publish(new NoteStatsPublished('n', 1, 0.5, true, null));
        $this->connection()->commit();

        self::assertCount(1, $this->outboxRows());
        self::assertSame([], $this->failedRows());
    }

    public function test_the_relay_publishes_an_event_that_no_handler_listens_to_without_complaint(): void
    {
        $this->connection()->beginTransaction();
        $this->events()->publish(new NoteStatsPublished('n', 1, 0.5, true, null));
        $this->connection()->commit();

        $this->consume('outbox', 1);

        self::assertSame([], $this->outboxRows());
        self::assertSame([], $this->failedRows());
        self::assertNotNull($this->broker()->take(self::QUEUE));
    }
}
