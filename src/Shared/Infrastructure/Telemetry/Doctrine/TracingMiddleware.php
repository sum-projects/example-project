<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use OpenTelemetry\API\Trace\TracerInterface;
use Override;

final readonly class TracingMiddleware implements Middleware
{
    public function __construct(private TracerInterface $tracer)
    {
    }

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new TracingDriver($driver, new StatementTracer($this->tracer));
    }
}
