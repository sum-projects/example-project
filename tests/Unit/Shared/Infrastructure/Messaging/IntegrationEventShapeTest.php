<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Messaging;

use App\Shared\Infrastructure\Messaging\IntegrationEventMap;
use App\Shared\Infrastructure\Messaging\IntegrationEventShape;
use App\Shared\Infrastructure\Messaging\IntegrationEventTypes;
use App\Shared\Infrastructure\Messaging\IntegrationEventTypesWarmer;
use App\Tests\Fixture\Event\FixtureIntegrationEvents;
use App\Tests\Support\Wiring\ArrayPropertyEvent;
use App\Tests\Support\Wiring\ExtraPublicPropertyEvent;
use App\Tests\Support\Wiring\NotPromotedEvent;
use App\Tests\Support\Wiring\NullableScalarsEvent;
use App\Tests\Support\Wiring\UnionTypeEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What an integration event has to look like, checked when the cache is warmed.
 */
final class IntegrationEventShapeTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function eventsThatCannotCrossTheWire(): iterable
    {
        yield 'a property that is an array' => [ArrayPropertyEvent::class, 'must be a string, int, float or bool'];
        yield 'a public property that is no constructor parameter' => [ExtraPublicPropertyEvent::class, 'is not a promoted constructor parameter'];
        yield 'a parameter that is not promoted' => [NotPromotedEvent::class, 'must be a promoted public property'];
        yield 'a union type' => [UnionTypeEvent::class, 'must be a string, int, float or bool'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('eventsThatCannotCrossTheWire')]
    public function test_the_warmer_refuses_an_event_the_wire_format_cannot_carry_both_ways(string $class, string $reason): void
    {
        $warmer = new IntegrationEventTypesWarmer(new IntegrationEventTypes([$this->mapOf($class)]));

        try {
            $warmer->warmUp(sys_get_temp_dir());
            self::fail('The event should have been refused.');
        } catch (\LogicException $failure) {
            self::assertStringContainsString('"tests.shape.v1" cannot cross the wire', $failure->getMessage());
            self::assertStringContainsString($reason, $failure->getMessage());
        }
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('eventsThatCannotCrossTheWire')]
    public function test_the_shape_names_the_class_it_refuses(string $class, string $reason): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains($reason);

        new IntegrationEventShape()->parametersOf($class);
    }

    public function test_nullable_scalars_are_accepted(): void
    {
        $warmer = new IntegrationEventTypesWarmer(new IntegrationEventTypes([$this->mapOf(NullableScalarsEvent::class)]));

        self::assertSame([], $warmer->warmUp(sys_get_temp_dir()));
    }

    public function test_the_parameters_of_an_accepted_event_come_in_the_order_of_the_constructor(): void
    {
        $parameters = new IntegrationEventShape()->parametersOf(NullableScalarsEvent::class);

        self::assertSame(['text', 'count', 'ratio', 'flag'], array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), $parameters));
    }

    public function test_the_fixture_events_are_accepted(): void
    {
        $warmer = new IntegrationEventTypesWarmer(new IntegrationEventTypes([new FixtureIntegrationEvents()]));

        self::assertSame([], $warmer->warmUp(sys_get_temp_dir()));
    }

    /**
     * @param class-string $class
     */
    private function mapOf(string $class): IntegrationEventMap
    {
        return new readonly class($class) implements IntegrationEventMap {
            /**
             * @param class-string $class
             */
            public function __construct(private string $class)
            {
            }

            #[\Override]
            public function events(): array
            {
                return ['tests.shape.v1' => $this->class];
            }
        };
    }
}
