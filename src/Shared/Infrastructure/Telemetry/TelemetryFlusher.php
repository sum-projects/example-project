<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry;

use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\SDK\Trace\TracerProviderInterface as SdkTracerProviderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

/**
 * Exports the spans of the unit of work that just ended: a request, a console command or a
 * message of a worker. Doing it after the response has gone keeps the export off the request.
 */
final readonly class TelemetryFlusher
{
    public function __construct(
        private TracerProviderInterface $tracerProvider,
        private LoggerInterface $logger,
    ) {
    }

    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: KernelEvents::TERMINATE, priority: -1024)]
    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: ConsoleEvents::TERMINATE, priority: -1024)]
    // Not on the events of a handled or a failed message: the worker dispatches those before it
    // acknowledges the message, and an export that waits for a collector would delay the acknowledgement.
    // This one comes after it, and also while the worker is idle, which costs nothing when no span is waiting.
    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: WorkerRunningEvent::class, priority: -1024)]
    public function flush(): void
    {
        if (!$this->tracerProvider instanceof SdkTracerProviderInterface) {
            return;
        }

        try {
            $this->tracerProvider->forceFlush();
        } catch (\Throwable $exception) {
            // Telemetry is never a reason for the work it describes to fail.
            $this->logger->warning('Exporting the spans failed.', ['exception' => $exception]);
        }
    }
}
