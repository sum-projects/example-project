<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain\Event;

use App\Sales\Domain\Event\DealEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DealEventsTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function provideDomainEventsOfSales(): iterable
    {
        $files = glob(\dirname(__DIR__, 5).'/src/Sales/Domain/Event/*.php');
        self::assertNotFalse($files);
        sort($files);

        foreach ($files as $file) {
            $class = 'App\\Sales\\Domain\\Event\\'.basename($file, '.php');
            self::assertTrue(class_exists($class) || interface_exists($class), \sprintf('%s is declared in %s.', $class, $file));

            if (DealEvent::class !== $class) {
                yield $class => [$class];
            }
        }
    }

    public function test_sales_records_at_least_one_domain_event(): void
    {
        self::assertNotSame([], iterator_to_array(self::provideDomainEventsOfSales()));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('provideDomainEventsOfSales')]
    public function test_every_domain_event_of_sales_is_a_deal_event_so_its_change_reaches_the_deals_list(string $class): void
    {
        self::assertTrue(
            is_a($class, DealEvent::class, true),
            \sprintf('%s does not implement %s, so the deals list would never show the change it records.', $class, DealEvent::class),
        );
    }
}
