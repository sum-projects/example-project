<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Clock;

use App\Shared\Domain\Clock;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class SymfonyClockTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    public function test_the_clock_service_tells_the_time_in_utc(): void
    {
        self::mockTime(new DateTimeImmutable('2026-01-01T12:00:00.123456+02:00'));

        $now = self::getContainer()->get(Clock::class)->now();

        self::assertSame('2026-01-01T10:00:00.123456 UTC', $now->format('Y-m-d\TH:i:s.u e'));
    }
}
