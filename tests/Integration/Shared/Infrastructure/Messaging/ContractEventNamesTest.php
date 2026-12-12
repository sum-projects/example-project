<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Shared\Infrastructure\Messaging\IntegrationEventTypes;
use App\Tests\Support\SharedKernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ContractEventNamesTest extends SharedKernelTestCase
{
    private const array PUBLISHED_NAMES = [
        'leads.lead_converted.v1',
        'sales.deal_projection_due.v1',
    ];

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function provideEventsOfEveryModule(): iterable
    {
        $files = glob(\dirname(__DIR__, 5).'/src/*/Contracts/Event/*.php');
        self::assertNotFalse($files);
        sort($files);

        foreach ($files as $file) {
            $module = basename(\dirname($file, 3));
            $class = \sprintf('App\\%s\\Contracts\\Event\\%s', $module, basename($file, '.php'));
            self::assertTrue(class_exists($class), \sprintf('%s is declared in %s.', $class, $file));

            yield $class => [$class, self::nameImpliedBy($module, basename($file, '.php'))];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePublishedNames(): iterable
    {
        foreach (self::PUBLISHED_NAMES as $name) {
            yield $name => [$name];
        }
    }

    public function test_at_least_one_module_publishes_an_event(): void
    {
        self::assertNotSame([], iterator_to_array(self::provideEventsOfEveryModule()));
    }

    #[DataProvider('providePublishedNames')]
    public function test_a_name_that_was_published_stays_registered(string $publishedName): void
    {
        self::assertTrue(
            self::eventTypes()->hasName($publishedName),
            \sprintf('%s was published once and may never change or disappear; register it again for its class.', $publishedName),
        );
    }

    public function test_every_name_a_module_registers_is_on_the_list_of_names_published_so_far(): void
    {
        $registered = array_values(array_filter(
            self::eventTypes()->names(),
            static fn (string $name): bool => !str_starts_with($name, 'tests.'),
        ));
        sort($registered);
        $published = self::PUBLISHED_NAMES;
        sort($published);

        self::assertSame($published, $registered, 'A name registered by a module, public or private, is permanent: add it to the list of names published so far, and never remove one.');
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('provideEventsOfEveryModule')]
    public function test_an_event_of_a_contract_keeps_its_published_name_or_takes_the_name_its_class_implies(string $class, string $impliedName): void
    {
        $types = self::eventTypes();
        self::assertTrue($types->knows($class), \sprintf('%s has no registered name.', $class));

        $registeredName = $types->nameOf($class);
        if (\in_array($registeredName, self::PUBLISHED_NAMES, true)) {
            return;
        }

        self::assertSame($impliedName, $registeredName, 'A new event takes the name its class implies when it is introduced.');
        self::fail(\sprintf('%s is a new name: add it to the names published so far in %s.', $registeredName, self::class));
    }

    private static function eventTypes(): IntegrationEventTypes
    {
        self::bootKernel();

        return self::getContainer()->get(IntegrationEventTypes::class);
    }

    private static function nameImpliedBy(string $module, string $shortName): string
    {
        self::assertMatchesRegularExpression('/^[A-Z][A-Za-z0-9]*V[1-9][0-9]*$/', $shortName, 'A contract event is named <Event>V<version>.');
        $versionMarker = (int) strrpos($shortName, 'V');
        $event = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', substr($shortName, 0, $versionMarker)));

        return \sprintf('%s.%s.v%s', strtolower($module), $event, substr($shortName, $versionMarker + 1));
    }
}
