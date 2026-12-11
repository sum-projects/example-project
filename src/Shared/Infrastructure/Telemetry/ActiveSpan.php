<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry;

use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanContextInterface;

final readonly class ActiveSpan
{
    public static function context(): ?SpanContextInterface
    {
        $context = Span::getCurrent()->getContext();

        return $context->isValid() ? $context : null;
    }
}
