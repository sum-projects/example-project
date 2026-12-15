<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Messaging;

use App\Shared\Infrastructure\Messaging\IntegrationEventMap;
use App\Shared\Infrastructure\Messaging\IntegrationEventTypes;
use App\Tests\Fixture\Event\FixtureIntegrationEvents;
use App\Tests\Fixture\Event\NoteStatsPublished;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use ArrayObject;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class IntegrationEventTypesTest extends TestCase
{
    public function test_a_registered_name_and_its_class_are_found_both_ways(): void
    {
        $types = new IntegrationEventTypes([new FixtureIntegrationEvents()]);

        self::assertSame('tests.note_written.v1', $types->nameOf(NoteWrittenIntegrationEvent::class));
        self::assertSame(NoteWrittenIntegrationEvent::class, $types->classOf('tests.note_written.v1'));
        self::assertTrue($types->knows(NoteWrittenIntegrationEvent::class));
        self::assertTrue($types->hasName('tests.note_written.v1'));
    }

    public function test_an_unregistered_class_and_name_are_unknown(): void
    {
        $types = new IntegrationEventTypes([new FixtureIntegrationEvents()]);

        self::assertFalse($types->knows(stdClass::class));
        self::assertFalse($types->hasName('tests.other.v1'));
    }

    public function test_the_maps_of_several_modules_are_merged(): void
    {
        $types = new IntegrationEventTypes([
            new FixtureIntegrationEvents(),
            $this->map(['other.thing_happened.v2' => stdClass::class]),
        ]);

        self::assertSame(stdClass::class, $types->classOf('other.thing_happened.v2'));
        self::assertSame(NoteStatsPublished::class, $types->classOf('tests.note_stats.v1'));
    }

    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function malformedNames(): iterable
    {
        yield 'no version' => ['tests.note_written'];
        yield 'no module' => ['note_written.v1'];
        yield 'upper case' => ['Tests.note_written.v1'];
        yield 'a version of zero' => ['tests.note_written.v0'];
        yield 'a version with a leading zero' => ['tests.note_written.v01'];
        yield 'a dash instead of an underscore' => ['tests.note-written.v1'];
        yield 'a trailing newline' => ["tests.note_written.v1\n"];
        yield 'an extra segment' => ['tests.note.written.v1'];
        yield 'a digit first' => ['1tests.note_written.v1'];
    }

    /**
     * @param non-empty-string $name
     */
    #[DataProvider('malformedNames')]
    public function test_a_name_that_breaks_the_convention_is_refused(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('is not a valid integration event name');

        new IntegrationEventTypes([$this->map([$name => stdClass::class])]);
    }

    public function test_a_name_registered_twice_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('is registered twice');

        new IntegrationEventTypes([
            $this->map(['tests.thing.v1' => stdClass::class]),
            $this->map(['tests.thing.v1' => ArrayObject::class]),
        ]);
    }

    public function test_a_class_registered_under_two_names_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('is registered under two names');

        new IntegrationEventTypes([
            $this->map(['tests.thing.v1' => stdClass::class]),
            $this->map(['tests.thing.v2' => stdClass::class]),
        ]);
    }

    public function test_the_name_of_an_unregistered_class_is_an_error(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new IntegrationEventTypes([])->nameOf(stdClass::class);
    }

    public function test_the_class_of_an_unregistered_name_is_an_error(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new IntegrationEventTypes([])->classOf('tests.nothing.v1');
    }

    /**
     * @param array<non-empty-string, class-string> $events
     */
    private function map(array $events): IntegrationEventMap
    {
        return new readonly class($events) implements IntegrationEventMap {
            /**
             * @param array<non-empty-string, class-string> $events
             */
            public function __construct(private array $events)
            {
            }

            #[Override]
            public function events(): array
            {
                return $this->events;
            }
        };
    }
}
