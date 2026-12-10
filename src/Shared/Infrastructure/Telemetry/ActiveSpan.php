<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry;

use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanContextInterface;

/**
 * The OpenTelemetry API keeps the active span in ambient context. This is the one place that
 * reads it, so that the rest of the application does not reach for a static.
 */
final readonly class ActiveSpan
{
    /**
     * The context of the active span, or null when no span is active or tracing is off.
     */
    public static function context(): ?SpanContextInterface
    {
        $context = Span::getCurrent()->getContext();

        return $context->isValid() ? $context : null;
    }
}
