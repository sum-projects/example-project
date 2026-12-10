<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Telemetry\RecordedSpans;

/**
 * The spans of a message leave after the worker has announced the message as handled, which is
 * before it acknowledges it, and never in the middle of the handling.
 */
final class TelemetryFlushTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->overrideEnvironment('OTEL_SDK_DISABLED', 'false');
        $this->overrideEnvironment('TESTS_BATCHED_SPANS', '1');
        $this->startMessagingTest();
    }

    public function test_the_spans_of_a_relayed_message_are_exported_after_the_worker_announced_it_as_handled(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        $this->consume('outbox', 1);

        self::assertSame(['handled', 'export'], \array_slice($this->orderOfEvents(), 0, 2));
    }

    public function test_nothing_is_exported_before_a_flush_asks_for_it(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame([], $this->orderOfEvents());
    }

    public function test_the_spans_of_a_consumed_message_are_exported_after_the_worker_announced_it_as_handled(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $this->consume('outbox', 1);
        $this->spans()->order = [];

        $this->consume('tests', 1);

        self::assertSame(['handled', 'export'], \array_slice($this->orderOfEvents(), 0, 2));
        self::assertContains('command AcknowledgeNote', array_map(static fn ($span): string => $span->getName(), $this->spans()->all()));
    }

    public function test_the_spans_of_a_failed_message_are_exported_after_the_worker_announced_it_as_failed(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'fail-in-consumer'));
        $this->consume('outbox', 1);
        $this->spans()->order = [];

        $this->consume('tests', 1);

        self::assertSame(['failed', 'export'], \array_slice($this->orderOfEvents(), 0, 2));
    }

    /**
     * @return list<string>
     */
    private function orderOfEvents(): array
    {
        return $this->spans()->order;
    }

    private function spans(): RecordedSpans
    {
        $spans = $this->service(RecordedSpans::class);
        self::assertInstanceOf(RecordedSpans::class, $spans);

        return $spans;
    }
}
