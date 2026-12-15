<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry;

use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\SDK\Trace\TracerProviderInterface as SdkTracerProviderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Throwable;

final readonly class TelemetryFlusher
{
    public function __construct(
        private TracerProviderInterface $tracerProvider,
        private LoggerInterface $logger,
    ) {
    }

    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: KernelEvents::TERMINATE, priority: -1024)]
    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: ConsoleEvents::TERMINATE, priority: -1024)]
    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: WorkerRunningEvent::class, priority: -1024)]
    public function flush(): void
    {
        if (!$this->tracerProvider instanceof SdkTracerProviderInterface) {
            return;
        }

        try {
            $this->tracerProvider->forceFlush();
        } catch (Throwable $exception) {
            $this->logger->warning('Exporting the spans failed.', ['exception' => $exception]);
        }
    }
}
