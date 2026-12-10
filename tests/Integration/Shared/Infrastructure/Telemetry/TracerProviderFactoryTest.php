<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Telemetry;

use App\Shared\Infrastructure\Telemetry\TracerProviderFactory;
use App\Tests\Support\Process\ServerProcess;
use OpenTelemetry\SDK\Trace\TracerProviderInterface;
use PHPUnit\Framework\TestCase;

final class TracerProviderFactoryTest extends TestCase
{
    public function test_more_spans_than_one_batch_are_not_exported_before_the_flush_asks_for_it(): void
    {
        $collector = ServerProcess::http();
        $provider = $this->providerFor($collector);
        $tracer = $provider->getTracer('tests');

        // The batch of the processor is 512 spans; a unit of work may well have more.
        for ($i = 0; $i < 600; ++$i) {
            $tracer->spanBuilder('work')->startSpan()->end();
        }

        self::assertSame([], $collector->seen());
    }

    public function test_the_spans_of_the_unit_of_work_are_exported_when_the_flush_asks_for_it(): void
    {
        $collector = ServerProcess::http();
        $provider = $this->providerFor($collector);
        $provider->getTracer('tests')->spanBuilder('work')->startSpan()->end();

        $provider->forceFlush();

        self::assertContains('POST /v1/traces HTTP/1.1', $collector->seen());
    }

    private function providerFor(ServerProcess $collector): TracerProviderInterface
    {
        $provider = new TracerProviderFactory()->create(false, 'http://127.0.0.1:'.$collector->port(), 'crm-tests');
        self::assertInstanceOf(TracerProviderInterface::class, $provider);

        return $provider;
    }
}
