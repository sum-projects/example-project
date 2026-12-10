<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\HttpClient;

use OpenTelemetry\API\Trace\TracerInterface;
use Psr\Http\Client\ClientInterface;

/**
 * Hands out a traced HTTP client, so that the code that builds a client for a service names no
 * OpenTelemetry type: only this namespace may (ADR 0016).
 */
final readonly class TracingHttpClientFactory
{
    public function __construct(private TracerInterface $tracer)
    {
    }

    public function decorate(ClientInterface $client): ClientInterface
    {
        return new TracingHttpClient($client, $this->tracer);
    }
}
