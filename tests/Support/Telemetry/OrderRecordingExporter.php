<?php declare(strict_types=1);

namespace App\Tests\Support\Telemetry;

use OpenTelemetry\SDK\Common\Future\CancellationInterface;
use OpenTelemetry\SDK\Common\Future\FutureInterface;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;

/**
 * Keeps what it exports and notes that an export happened.
 */
final readonly class OrderRecordingExporter implements SpanExporterInterface
{
    public function __construct(private RecordedSpans $spans)
    {
    }

    #[\Override]
    public function export(iterable $batch, ?CancellationInterface $cancellation = null): FutureInterface
    {
        $this->spans->order[] = 'export';

        return $this->spans->exporter->export($batch, $cancellation);
    }

    #[\Override]
    public function shutdown(?CancellationInterface $cancellation = null): bool
    {
        return true;
    }

    #[\Override]
    public function forceFlush(?CancellationInterface $cancellation = null): bool
    {
        return true;
    }
}
