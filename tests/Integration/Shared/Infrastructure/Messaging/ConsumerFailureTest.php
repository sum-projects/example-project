<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Sql;

final class ConsumerFailureTest extends MessagingTestCase
{
    private const int FIRST_ATTEMPT_AND_THREE_RETRIES = 4;

    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_failing_consumer_sends_the_message_back_to_its_queue_with_a_retry_count_of_one(): void
    {
        $this->failingEventInTheQueue();

        $this->consume('tests', 1);

        $message = $this->broker()->take(self::QUEUE, 10);
        self::assertNotNull($message, 'The message did not come back to the queue.');
        self::assertSame('1', $message->headers['retry-count']);
        self::assertSame([], $this->failedRows());
    }

    public function test_a_message_that_exhausts_its_retries_leaves_exactly_one_row_in_the_failed_transport(): void
    {
        $this->failingEventInTheQueue();

        $this->consume('tests', self::FIRST_ATTEMPT_AND_THREE_RETRIES, 30);

        self::assertCount(1, $this->failedRows());
    }

    public function test_the_failed_row_keeps_the_error_that_stopped_the_message(): void
    {
        $this->failingEventInTheQueue();
        $this->consume('tests', self::FIRST_ATTEMPT_AND_THREE_RETRIES, 30);

        $row = $this->failedRows()[0];

        self::assertStringContainsString('The consumer failed.', Sql::text($row, 'body').Sql::text($row, 'headers'));
        self::assertSame('failed', $row['queue_name']);
    }

    public function test_a_message_that_exhausted_its_retries_is_no_longer_in_the_queue(): void
    {
        $this->failingEventInTheQueue();
        $this->consume('tests', self::FIRST_ATTEMPT_AND_THREE_RETRIES, 30);

        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    public function test_a_failing_consumer_leaves_no_effect_behind(): void
    {
        $id = $this->failingEventInTheQueue();

        $this->consume('tests', 1);

        self::assertFalse($this->queries()->ask(new FindNote($id), NoteView::class)->acknowledged);
    }

    private function failingEventInTheQueue(): string
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, NoteWrittenIntegrationEvent::FAIL_IN_CONSUMER));
        $this->consume('outbox', 1);

        return $id;
    }
}
