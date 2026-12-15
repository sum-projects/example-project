<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Bus;

use App\Shared\Infrastructure\Telemetry\SpanFailure;
use Closure;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\TracerInterface;
use Symfony\Component\Messenger\Envelope;
use Throwable;

final readonly class PublishTracer
{
    public function __construct(
        private TracerInterface $tracer,
        private TraceContextCarrier $carrier,
    ) {
    }

    /**
     * @param Closure(Envelope): void $publish
     */
    public function publishing(Envelope $envelope, string $eventName, Closure $publish): void
    {
        $span = $this->tracer->spanBuilder('publish '.$eventName)
            ->setSpanKind(SpanKind::KIND_PRODUCER)
            ->setAttribute('messaging.system', 'rabbitmq')
            ->setAttribute('messaging.operation.type', 'send')
            ->startSpan();
        $scope = $span->activate();

        try {
            $publish($this->carrier->stamp($envelope));
        } catch (Throwable $exception) {
            SpanFailure::record($span, $exception);

            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }
}
