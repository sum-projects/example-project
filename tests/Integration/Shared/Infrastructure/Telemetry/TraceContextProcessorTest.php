<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Telemetry;

use App\Shared\Infrastructure\Telemetry\Log\TraceContextProcessor;
use App\Tests\Support\Telemetry\SpanRecorder;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use OpenTelemetry\API\Trace\Span;
use PHPUnit\Framework\TestCase;

final class TraceContextProcessorTest extends TestCase
{
    public function test_a_record_logged_under_an_active_span_carries_its_trace_and_span_ids(): void
    {
        $recorder = SpanRecorder::create();

        $processed = $recorder->inRootSpan('work', function (): LogRecord {
            $context = Span::getCurrent()->getContext();

            $record = new TraceContextProcessor()($this->record());

            self::assertSame($context->getTraceId(), $record->extra['trace_id'] ?? null);
            self::assertSame($context->getSpanId(), $record->extra['span_id'] ?? null);

            return $record;
        });

        self::assertIsString($processed->extra['trace_id']);
        self::assertIsString($processed->extra['span_id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $processed->extra['trace_id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $processed->extra['span_id']);
    }

    public function test_a_record_logged_inside_a_child_span_carries_the_id_of_the_child(): void
    {
        $recorder = SpanRecorder::create();

        $recorder->inRootSpan('parent', function () use ($recorder): void {
            $parentSpanId = Span::getCurrent()->getContext()->getSpanId();
            $child = $recorder->tracer()->spanBuilder('child')->startSpan();
            $scope = $child->activate();

            try {
                $record = new TraceContextProcessor()($this->record());
            } finally {
                $scope->detach();
                $child->end();
            }

            self::assertSame($child->getContext()->getSpanId(), $record->extra['span_id'] ?? null);
            self::assertNotSame($parentSpanId, $record->extra['span_id']);
            self::assertSame($child->getContext()->getTraceId(), $record->extra['trace_id'] ?? null);
        });
    }

    public function test_a_record_logged_without_an_active_span_is_left_untouched(): void
    {
        $record = new TraceContextProcessor()($this->record());

        self::assertSame([], $record->extra);
    }

    public function test_the_processor_keeps_the_extra_fields_that_are_already_there(): void
    {
        $recorder = SpanRecorder::create();

        $record = $recorder->inRootSpan(
            'work',
            fn (): LogRecord => new TraceContextProcessor()($this->record(['user' => 'someone'])),
        );

        self::assertSame('someone', $record->extra['user']);
        self::assertArrayHasKey('trace_id', $record->extra);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function record(array $extra = []): LogRecord
    {
        return new LogRecord(new DateTimeImmutable('2026-01-01T00:00:00+00:00'), 'app', Level::Info, 'A message.', [], $extra);
    }
}
