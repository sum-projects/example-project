<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\ReceivedMessage;
use App\Tests\Support\Sql;

final class RelayTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_the_relay_turns_one_row_of_the_outbox_into_one_message_on_the_exchange(): void
    {
        [, $message] = $this->relay();

        self::assertSame('tests.note_written.v1', $message->routingKey);
        self::assertNull($this->broker()->take(self::QUEUE, 0.3), 'Exactly one message is expected.');
    }

    public function test_the_message_has_the_body_of_the_row_unchanged(): void
    {
        [$row, $message] = $this->relay();

        self::assertSame($row['body'], $message->body);
    }

    public function test_the_message_carries_the_headers_of_the_wire_format(): void
    {
        [$row, $message] = $this->relay();

        $stored = json_decode(Sql::text($row, 'headers'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($stored);
        self::assertSame('tests.note_written.v1', $message->headers['type']);
        self::assertSame($stored['id'], $message->headers['id']);
        self::assertArrayNotHasKey('retry-count', $message->headers);
    }

    public function test_the_message_carries_the_properties_of_the_wire_format(): void
    {
        [$row, $message] = $this->relay();

        $stored = json_decode(Sql::text($row, 'headers'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($stored);
        self::assertSame('application/json', $message->contentType);
        self::assertSame(2, $message->deliveryMode);
        self::assertSame($stored['id'], $message->messageId);
        self::assertSame('tests.note_written.v1', $message->type);
        self::assertSame('crm', $message->appId);
    }

    public function test_the_row_is_gone_once_the_message_is_published(): void
    {
        $this->relay();

        self::assertSame([], $this->outboxRows());
    }

    public function test_no_handler_runs_for_the_message_in_the_relay(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        $this->consume('outbox', 1);

        self::assertFalse($this->queries()->ask(new FindNote($id), NoteView::class)->acknowledged);
    }

    public function test_a_telemetry_that_is_off_puts_no_trace_context_on_the_row_or_the_message(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $row = $this->outboxRows()[0];
        $this->consume('outbox', 1);
        $message = $this->broker()->take(self::QUEUE);

        self::assertNotNull($message);
        self::assertStringNotContainsString('traceparent', Sql::text($row, 'headers'));
        self::assertArrayNotHasKey('traceparent', $message->headers);
    }

    public function test_an_unreachable_broker_leaves_the_event_in_the_outbox_and_publishes_nothing(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $body = $this->outboxRows()[0]['body'];
        $this->pointAtClosedPort('RABBITMQ_URL');
        $this->rebootKernel();

        $this->consume('outbox', 1, 20);

        $rows = $this->outboxRows();
        self::assertCount(1, $rows);
        self::assertSame($body, $rows[0]['body']);
        $this->restoreEnvironment();
        self::assertNull($this->broker()->take(self::QUEUE, 0.5));
    }

    /**
     * @return array{array<string, mixed>, ReceivedMessage}
     */
    private function relay(): array
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $rows = $this->outboxRows();
        self::assertCount(1, $rows);

        $this->consume('outbox', 1);

        $message = $this->broker()->take(self::QUEUE);
        self::assertNotNull($message, 'The relay published nothing.');

        return [$rows[0], $message];
    }
}
