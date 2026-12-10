<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\ReceivedMessage;
use App\Tests\Support\Sql;
use App\Tests\Support\Telemetry\RecordedSpans;

/**
 * One trace from the command that stores an event to the command the consumer dispatches, over the
 * outbox, the relay and the broker, with an in-memory exporter in place of the collector.
 */
final class TraceAcrossMessagingTest extends MessagingTestCase
{
    private const string EVENT = 'tests.note_written.v1';

    protected function setUp(): void
    {
        $this->overrideEnvironment('OTEL_SDK_DISABLED', 'false');
        $this->startMessagingTest();
    }

    public function test_every_span_of_the_journey_belongs_to_one_trace(): void
    {
        $this->journey();

        $traceIds = array_unique(array_map(
            static fn ($span): string => $span->getTraceId(),
            array_filter($this->spans()->all(), static fn ($span): bool => '' !== $span->getName()),
        ));
        self::assertCount(1, $traceIds);
    }

    public function test_the_spans_form_the_chain_command_store_relay_publish_process_command(): void
    {
        $this->journey();

        $spans = $this->spans();
        self::assertSame([
            'command AcknowledgeNote',
            'process '.self::EVENT,
            'publish '.self::EVENT,
            'relay '.self::EVENT,
            'store '.self::EVENT,
            'event NoteWritten',
            'command WriteNote',
        ], $spans->ancestry($spans->named('command AcknowledgeNote')));
    }

    public function test_the_stored_row_and_the_broker_message_carry_the_trace_context(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $row = $this->outboxRows()[0];
        $this->consume('outbox', 1);
        $message = $this->broker()->take(self::QUEUE);

        self::assertNotNull($message);
        self::assertMatchesRegularExpression('/^00-[0-9a-f]{32}-[0-9a-f]{16}-[0-9a-f]{2}$/', $this->traceparentOfRow($row));
        self::assertMatchesRegularExpression('/^00-[0-9a-f]{32}-[0-9a-f]{16}-[0-9a-f]{2}$/', $this->traceparentOf($message));
    }

    public function test_the_message_carries_the_context_of_the_publish_span_and_the_row_that_of_the_store_span(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $row = $this->outboxRows()[0];
        $this->consume('outbox', 1);
        $message = $this->broker()->take(self::QUEUE);

        self::assertNotNull($message);
        self::assertSame($this->spans()->named('store '.self::EVENT)->getSpanId(), explode('-', $this->traceparentOfRow($row))[2]);
        self::assertSame($this->spans()->named('publish '.self::EVENT)->getSpanId(), explode('-', $this->traceparentOf($message))[2]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function traceparentOfRow(array $row): string
    {
        $headers = json_decode(Sql::text($row, 'headers'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($headers);
        self::assertIsString($headers['traceparent'] ?? null);

        return $headers['traceparent'];
    }

    private function traceparentOf(ReceivedMessage $message): string
    {
        $traceparent = $message->headers['traceparent'] ?? null;
        self::assertIsString($traceparent);

        return $traceparent;
    }

    private function journey(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $this->consume('outbox', 1);
        $this->consume('tests', 1);
    }

    private function spans(): RecordedSpans
    {
        $spans = $this->service(RecordedSpans::class);
        self::assertInstanceOf(RecordedSpans::class, $spans);

        return $spans;
    }
}
