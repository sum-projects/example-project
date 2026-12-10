<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Bus;

use App\Shared\Infrastructure\Messaging\TraceContextStamp;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\Context\ContextInterface;
use Symfony\Component\Messenger\Envelope;

/**
 * Moves the trace context between the current span and the stamp that travels with a message.
 * It is the one place where a message and the W3C headers meet.
 */
final readonly class TraceContextCarrier
{
    /**
     * The envelope with the context of the active span, or unchanged when no span is active.
     */
    public function stamp(Envelope $envelope): Envelope
    {
        $carrier = [];
        TraceContextPropagator::getInstance()->inject($carrier);
        /** @var array<string, string> $carrier */
        $traceparent = $carrier['traceparent'] ?? null;
        if (null === $traceparent) {
            return $envelope;
        }

        return $envelope
            ->withoutAll(TraceContextStamp::class)
            ->with(new TraceContextStamp($traceparent, $carrier['tracestate'] ?? null));
    }

    /**
     * The context the message carries, or the current one when it carries none.
     */
    public function extract(Envelope $envelope): ?ContextInterface
    {
        $stamp = $envelope->last(TraceContextStamp::class);
        if (!$stamp instanceof TraceContextStamp) {
            return null;
        }

        $carrier = ['traceparent' => $stamp->traceparent];
        if (null !== $stamp->tracestate) {
            $carrier['tracestate'] = $stamp->tracestate;
        }

        return TraceContextPropagator::getInstance()->extract($carrier);
    }
}
