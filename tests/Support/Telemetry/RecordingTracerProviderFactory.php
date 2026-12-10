<?php declare(strict_types=1);

namespace App\Tests\Support\Telemetry;

use OpenTelemetry\API\Common\Time\Clock;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessor;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;

final readonly class RecordingTracerProviderFactory
{
    public function __construct(private RecordedSpans $spans)
    {
    }

    /**
     * @param bool $batched spans leave when the flusher asks, as in production, and not when they end
     */
    public function create(bool $disabled, bool $batched = false): TracerProviderInterface
    {
        if ($disabled) {
            return new NoopTracerProvider();
        }

        if ($batched) {
            return new TracerProvider(new BatchSpanProcessor(new OrderRecordingExporter($this->spans), Clock::getDefault(), autoFlush: false));
        }

        return new TracerProvider(new SimpleSpanProcessor($this->spans->exporter));
    }
}
