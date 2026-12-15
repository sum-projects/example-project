<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Log;

use App\Shared\Infrastructure\Telemetry\ActiveSpan;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Override;

final readonly class TraceContextProcessor implements ProcessorInterface
{
    #[Override]
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = ActiveSpan::context();
        if (null === $context) {
            return $record;
        }

        $record->extra['trace_id'] = $context->getTraceId();
        $record->extra['span_id'] = $context->getSpanId();

        return $record;
    }
}
