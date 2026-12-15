<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Messaging;

use App\Leads\Infrastructure\Messaging\LeadsIntegrationEvents;
use App\Sales\Application\Projection\DealProjectionDue;
use App\Sales\Infrastructure\Messaging\SalesMessageNames;
use App\Shared\Infrastructure\Messaging\IntegrationEventMap;
use App\Shared\Infrastructure\Messaging\IntegrationEventShape;
use App\Shared\Infrastructure\Messaging\IntegrationEventTypes;
use App\Shared\Infrastructure\Messaging\IntegrationEventTypesWarmer;
use App\Tests\Fixture\Event\FixtureIntegrationEvents;
use App\Tests\Fixture\Event\NoteStatsPublished;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Fixture\Event\UnregisteredEvent;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IntegrationEventTypesWarmerTest extends TestCase
{
    public function test_the_warmer_accepts_a_map_whose_classes_exist(): void
    {
        $warmer = new IntegrationEventTypesWarmer(new IntegrationEventTypes([new FixtureIntegrationEvents()]));

        self::assertSame([], $warmer->warmUp(sys_get_temp_dir()));
    }

    public function test_the_warmer_refuses_a_registered_class_that_does_not_exist(): void
    {
        $map = new readonly class implements IntegrationEventMap {
            /**
             * @return class-string
             */
            private static function classNamed(string $name): string
            {
                /** @var class-string $class */
                $class = $name;

                return $class;
            }

            #[Override]
            public function events(): array
            {
                return ['tests.missing.v1' => self::classNamed('App\\Tests\\Fixture\\Event\\DoesNotExist')];
            }
        };
        $warmer = new IntegrationEventTypesWarmer(new IntegrationEventTypes([$map]));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"tests.missing.v1" is registered for App\Tests\Fixture\Event\DoesNotExist, which does not exist');

        $warmer->warmUp(sys_get_temp_dir());
    }

    public function test_the_warmer_is_not_optional(): void
    {
        $warmer = new IntegrationEventTypesWarmer(new IntegrationEventTypes([]));

        self::assertFalse($warmer->isOptional());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bindingKeysThatAreNoExactName(): iterable
    {
        yield 'a wildcard for one word' => ['tests.*.v1'];
        yield 'a wildcard for any words' => ['tests.#'];
        yield 'a key that is no registered name' => ['tests.nobody_registered.v1'];
    }

    #[DataProvider('bindingKeysThatAreNoExactName')]
    public function test_the_warmer_refuses_a_binding_key_that_is_no_exact_registered_name(string $key): void
    {
        $warmer = $this->warmerFor(['tests' => [NoteWrittenIntegrationEvent::class]], ['tests' => ['tests.note_written.v1', $key]]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"tests"');
        $this->expectExceptionMessageIsOrContains($key);

        $warmer->warmUp(sys_get_temp_dir());
    }

    public function test_the_warmer_refuses_a_handled_event_that_no_map_registers(): void
    {
        $warmer = $this->warmerFor(['tests' => [UnregisteredEvent::class]], ['tests' => ['tests.note_written.v1']]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(UnregisteredEvent::class.', which no IntegrationEventMap registers');

        $warmer->warmUp(sys_get_temp_dir());
    }

    public function test_the_warmer_refuses_a_handled_event_that_is_missing_from_the_bindings_of_its_transport(): void
    {
        $warmer = $this->warmerFor(['tests' => [NoteWrittenIntegrationEvent::class, NoteStatsPublished::class]], ['tests' => ['tests.note_written.v1']]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"tests.note_stats.v1", but the queue of that transport is not bound to it');

        $warmer->warmUp(sys_get_temp_dir());
    }

    public function test_the_warmer_refuses_a_handled_event_for_a_transport_that_binds_nothing(): void
    {
        $warmer = $this->warmerFor(['tests' => [NoteWrittenIntegrationEvent::class]], []);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('not bound to it');

        $warmer->warmUp(sys_get_temp_dir());
    }

    public function test_the_warmer_accepts_a_setup_whose_bindings_and_handlers_agree(): void
    {
        $warmer = $this->warmerFor(
            ['tests' => [NoteWrittenIntegrationEvent::class]],
            ['tests' => ['tests.note_written.v1', 'tests.note_stats.v1']],
        );

        self::assertSame([], $warmer->warmUp(sys_get_temp_dir()));
    }

    public function test_the_warmer_refuses_a_transport_that_binds_the_private_message_of_another_module(): void
    {
        $warmer = $this->warmerOfTheModules(['customers' => ['sales.deal_projection_due.v1']]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The transport "customers" binds its queue to "sales.deal_projection_due.v1"');
        $this->expectExceptionMessageIsOrContains(DealProjectionDue::class);
        $this->expectExceptionMessageIsOrContains('Only that module hears it');

        $warmer->warmUp(sys_get_temp_dir());
    }

    public function test_the_warmer_accepts_a_module_that_binds_its_own_private_message(): void
    {
        $warmer = $this->warmerOfTheModules(['sales' => ['sales.deal_projection_due.v1']]);

        self::assertSame([], $warmer->warmUp(sys_get_temp_dir()));
    }

    public function test_the_warmer_accepts_a_module_that_binds_the_published_event_of_another_module(): void
    {
        $warmer = $this->warmerOfTheModules(['sales' => ['leads.lead_converted.v1']]);

        self::assertSame([], $warmer->warmUp(sys_get_temp_dir()));
    }

    /**
     * @param array<string, list<string>> $bindings
     */
    private function warmerOfTheModules(array $bindings): IntegrationEventTypesWarmer
    {
        return new IntegrationEventTypesWarmer(
            new IntegrationEventTypes([new LeadsIntegrationEvents(), new SalesMessageNames()]),
            new IntegrationEventShape(),
            [],
            $bindings,
        );
    }

    /**
     * @param array<string, list<class-string>> $consumed
     * @param array<string, list<string>>       $bindings
     */
    private function warmerFor(array $consumed, array $bindings): IntegrationEventTypesWarmer
    {
        return new IntegrationEventTypesWarmer(new IntegrationEventTypes([new FixtureIntegrationEvents()]), new IntegrationEventShape(), $consumed, $bindings);
    }
}
