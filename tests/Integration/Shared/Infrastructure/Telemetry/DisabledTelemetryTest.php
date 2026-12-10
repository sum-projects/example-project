<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Telemetry;

use App\Shared\Infrastructure\Telemetry\ActiveSpan;
use App\Shared\Infrastructure\Telemetry\TracerProviderFactory;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\SDK\Trace\TracerProviderInterface as SdkTracerProviderInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DisabledTelemetryTest extends KernelTestCase
{
    public function test_the_tracer_provider_of_the_test_environment_does_nothing(): void
    {
        $provider = self::getContainer()->get(TracerProviderInterface::class);

        self::assertInstanceOf(NoopTracerProvider::class, $provider);
    }

    public function test_a_disabled_factory_builds_a_provider_that_does_nothing(): void
    {
        $provider = new TracerProviderFactory()->create(true, 'http://127.0.0.1:1', 'crm-api');

        self::assertInstanceOf(NoopTracerProvider::class, $provider);
    }

    public function test_an_enabled_factory_builds_a_provider_of_the_sdk(): void
    {
        $provider = new TracerProviderFactory()->create(false, 'http://127.0.0.1:1', 'crm-api');

        self::assertInstanceOf(SdkTracerProviderInterface::class, $provider);
    }

    public function test_a_span_of_a_disabled_tracer_is_never_the_active_span(): void
    {
        $provider = self::getContainer()->get(TracerProviderInterface::class);

        $span = $provider->getTracer('tests')->spanBuilder('work')->startSpan();
        $scope = $span->activate();

        try {
            self::assertNull(ActiveSpan::context());
        } finally {
            $scope->detach();
            $span->end();
        }
    }
}
