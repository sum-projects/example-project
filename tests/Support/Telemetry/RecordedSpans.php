<?php declare(strict_types=1);

namespace App\Tests\Support\Telemetry;

use LogicException;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;

final class RecordedSpans
{
    public readonly InMemoryExporter $exporter;

    /** @var list<string> */
    public array $order = [];

    public function __construct()
    {
        $this->exporter = new InMemoryExporter();
    }

    /**
     * @return list<SpanDataInterface>
     */
    public function all(): array
    {
        $spans = [];
        foreach ($this->exporter->getSpans() as $span) {
            if ($span instanceof SpanDataInterface) {
                $spans[] = $span;
            }
        }

        return $spans;
    }

    public function named(string $name): SpanDataInterface
    {
        foreach ($this->all() as $span) {
            if ($span->getName() === $name) {
                return $span;
            }
        }

        throw new LogicException(\sprintf('No span named "%s"; there are: %s.', $name, implode(', ', array_map(static fn (SpanDataInterface $span): string => $span->getName(), $this->all()))));
    }

    /**
     * @return list<string>
     */
    public function ancestry(SpanDataInterface $span): array
    {
        $names = [$span->getName()];
        $bySpanId = [];
        foreach ($this->all() as $candidate) {
            $bySpanId[$candidate->getSpanId()] = $candidate;
        }

        while (isset($bySpanId[$span->getParentSpanId()])) {
            $span = $bySpanId[$span->getParentSpanId()];
            $names[] = $span->getName();
        }

        return $names;
    }

    public static function everythingIn(SpanDataInterface $span): string
    {
        $text = [$span->getName(), json_encode($span->getAttributes()->toArray(), \JSON_PARTIAL_OUTPUT_ON_ERROR), $span->getStatus()->getDescription()];
        foreach ($span->getEvents() as $event) {
            $text[] = $event->getName();
            $text[] = json_encode($event->getAttributes()->toArray(), \JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        return implode("\n", array_map(strval(...), $text));
    }
}
