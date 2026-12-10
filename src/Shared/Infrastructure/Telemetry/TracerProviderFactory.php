<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry;

use Nyholm\Psr7\Factory\Psr17Factory;
use OpenTelemetry\API\Common\Time\Clock;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\Contrib\Otlp\ContentTypes;
use OpenTelemetry\Contrib\Otlp\SpanExporter;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Common\Export\Http\PsrTransportFactory;
use OpenTelemetry\SDK\Resource\ResourceInfo;
use OpenTelemetry\SDK\Resource\ResourceInfoFactory;
use OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use OpenTelemetry\SemConv\Attributes\ServiceAttributes;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * Builds the tracer provider as a container service instead of registering the SDK
 * globally, so a test can replace it. Nothing here connects anywhere: with telemetry off the
 * provider does nothing, and with it on the exporter connects only when it exports.
 */
final readonly class TracerProviderFactory
{
    // The collector is a development tool; an export that it does not answer must not hold up a request.
    private const float EXPORT_TIMEOUT_SECONDS = 1.0;

    public function create(bool $disabled, string $endpoint, string $serviceName): TracerProviderInterface
    {
        if ($disabled) {
            return new NoopTracerProvider();
        }

        $psr17 = new Psr17Factory();
        $transport = new PsrTransportFactory(
            new Psr18Client(HttpClient::create(['timeout' => self::EXPORT_TIMEOUT_SECONDS]), $psr17, $psr17),
            $psr17,
            $psr17,
        )->create(
            rtrim($endpoint, '/').'/v1/traces',
            ContentTypes::PROTOBUF,
            timeout: self::EXPORT_TIMEOUT_SECONDS,
            maxRetries: 1,
        );

        return new TracerProvider(
            // Spans are exported when TelemetryFlusher asks, at the end of the unit of work, and never
            // in the middle of it. Above the queue of 2048 spans a unit of work loses the rest.
            new BatchSpanProcessor(new SpanExporter($transport), Clock::getDefault(), autoFlush: false),
            resource: ResourceInfoFactory::defaultResource()->merge(
                ResourceInfo::create(Attributes::create([ServiceAttributes::SERVICE_NAME => $serviceName])),
            ),
        );
    }
}
