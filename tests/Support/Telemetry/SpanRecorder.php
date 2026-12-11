<?php declare(strict_types=1);

namespace App\Tests\Support\Telemetry;

use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;

final readonly class SpanRecorder
{
    private function __construct(private InMemoryExporter $exporter, private TracerProvider $provider)
    {
    }

    public static function create(): self
    {
        $exporter = new InMemoryExporter();

        return new self($exporter, new TracerProvider(new SimpleSpanProcessor($exporter)));
    }

    public function tracer(): TracerInterface
    {
        return $this->provider->getTracer('tests');
    }

    /**
     * @template T
     *
     * @param non-empty-string $name
     * @param callable(): T    $work
     *
     * @return T
     */
    public function inRootSpan(string $name, callable $work): mixed
    {
        $span = $this->tracer()->spanBuilder($name)->startSpan();
        $scope = $span->activate();

        try {
            return $work();
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /**
     * @return list<SpanDataInterface>
     */
    public function spans(): array
    {
        $spans = [];
        foreach ($this->exporter->getSpans() as $span) {
            if ($span instanceof SpanDataInterface) {
                $spans[] = $span;
            }
        }

        return $spans;
    }

    /**
     * @return list<SpanDataInterface>
     */
    public function spansBelow(string $rootName): array
    {
        return array_values(array_filter(
            $this->spans(),
            static fn (SpanDataInterface $span): bool => $span->getName() !== $rootName,
        ));
    }
}
