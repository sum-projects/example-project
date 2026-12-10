<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * The W3C Trace Context of the hop that sent the message, as the headers `traceparent` and
 * `tracestate` of the wire format. Telemetry writes and reads it; the serializer only carries it.
 */
final readonly class TraceContextStamp implements StampInterface
{
    public function __construct(
        public string $traceparent,
        public ?string $tracestate = null,
    ) {
    }
}
