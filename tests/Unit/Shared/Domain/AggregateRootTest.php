<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\AggregateRoot;
use App\Shared\Domain\DomainEvent;
use PHPUnit\Framework\TestCase;

final class AggregateRootTest extends TestCase
{
    public function test_a_fresh_aggregate_releases_no_events(): void
    {
        self::assertSame([], self::aggregate()->releaseEvents());
    }

    public function test_events_are_released_in_the_order_they_were_recorded(): void
    {
        $aggregate = self::aggregate();
        $first = self::event('2026-01-01');
        $second = self::event('2026-01-02');
        $third = self::event('2026-01-03');

        $aggregate->happen($first);
        $aggregate->happen($second);
        $aggregate->happen($third);

        self::assertSame([$first, $second, $third], $aggregate->releaseEvents());
    }

    public function test_a_second_release_returns_no_events(): void
    {
        $aggregate = self::aggregate();
        $aggregate->happen(self::event('2026-01-01'));
        $aggregate->releaseEvents();

        self::assertSame([], $aggregate->releaseEvents());
    }

    public function test_events_recorded_after_a_release_appear_only_in_the_next_one(): void
    {
        $aggregate = self::aggregate();
        $before = self::event('2026-01-01');
        $after = self::event('2026-01-02');

        $aggregate->happen($before);
        $firstRelease = $aggregate->releaseEvents();
        $aggregate->happen($after);

        self::assertSame([$before], $firstRelease);
        self::assertSame([$after], $aggregate->releaseEvents());
    }

    private static function aggregate(): RecordingAggregate
    {
        return new RecordingAggregate();
    }

    private static function event(string $occurredAt): DomainEvent
    {
        return new SomethingHappened(new \DateTimeImmutable($occurredAt));
    }
}

/**
 * @internal
 */
final class RecordingAggregate extends AggregateRoot
{
    public function happen(DomainEvent $event): void
    {
        $this->record($event);
    }
}

/**
 * @internal
 */
final readonly class SomethingHappened implements DomainEvent
{
    public function __construct(public \DateTimeImmutable $occurredAt)
    {
    }
}
