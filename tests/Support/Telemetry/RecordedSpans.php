<?php declare(strict_types=1);

namespace App\Tests\Support\Telemetry;

use OpenTelemetry\SDK\Trace\SpanDataInterface;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;

/**
 * The finished spans of the application under test, once a test has turned telemetry on, and the
 * order in which things happened to them.
 */
final class RecordedSpans
{
    public readonly InMemoryExporter $exporter;

    /** @var list<string> what happened, in order: "export", and what a spy noted */
    public array $order = [];

    public function __construct()
    {
        $this->exporter = new InMemoryExporter();
    }

    /**
     * @return list<SpanDataInterface> in the order they ended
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

        throw new \LogicException(\sprintf('No span named "%s"; there are: %s.', $name, implode(', ', array_map(static fn (SpanDataInterface $span): string => $span->getName(), $this->all()))));
    }

    /**
     * @return list<string> the names of the spans from the one given up to the root of its trace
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

    /**
     * Everything a span says, as one string: its name, attributes, events and status.
     */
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
