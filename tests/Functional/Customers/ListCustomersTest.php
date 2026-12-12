<?php declare(strict_types=1);

namespace App\Tests\Functional\Customers;

use App\Customers\Contracts\Command\ArchiveCustomer;
use App\Customers\Contracts\Query\CustomerList;
use App\Customers\Contracts\Query\CustomerView;
use App\Customers\Contracts\Query\ListCustomers;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Customers\CustomersTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ListCustomersTest extends CustomersTestCase
{
    public function test_without_customers_the_list_is_empty_with_its_defaults(): void
    {
        $list = $this->list(new ListCustomers());

        self::assertSame([], $list->items);
        self::assertSame(1, $list->page);
        self::assertSame(20, $list->perPage);
        self::assertSame(0, $list->total);
    }

    public function test_the_list_holds_the_customers_from_the_newest_to_the_oldest(): void
    {
        self::mockTime('2026-11-14T10:00:00Z');
        $old = $this->registered();
        self::mockTime('2026-11-14T11:00:00Z');
        $new = $this->registered();

        $list = $this->list(new ListCustomers());

        self::assertSame([$new, $old], array_map(static fn (CustomerView $view): string => $view->id, $list->items));
        self::assertSame(2, $list->total);
    }

    public function test_the_list_is_filtered_by_status(): void
    {
        $active = $this->registered();
        $archived = $this->registered();
        $this->commands()->dispatch(new ArchiveCustomer($archived));

        self::assertSame([$active], $this->ids(new ListCustomers(status: 'active')));
        self::assertSame([$archived], $this->ids(new ListCustomers(status: 'archived')));
    }

    public function test_the_pages_split_the_list_and_a_page_past_the_end_is_empty_with_the_total(): void
    {
        foreach (range(1, 3) as $n) {
            self::mockTime(\sprintf('2026-11-14T1%d:00:00Z', $n));
            $this->registered();
        }

        self::assertCount(2, $this->list(new ListCustomers(perPage: 2))->items);
        self::assertCount(1, $this->list(new ListCustomers(page: 2, perPage: 2))->items);
        $past = $this->list(new ListCustomers(page: 3, perPage: 2));
        self::assertSame([], $past->items);
        self::assertSame(3, $past->total);
        self::assertSame(3, $past->page);
    }

    /**
     * @return iterable<string, array{ListCustomers, string}>
     */
    public static function provideQueriesThatAreRefused(): iterable
    {
        yield 'an unknown status' => [new ListCustomers(status: 'deleted'), 'status'];
        yield 'an empty status' => [new ListCustomers(status: ''), 'status'];
        yield 'page zero' => [new ListCustomers(page: 0), 'page'];
        yield 'a page size of zero' => [new ListCustomers(perPage: 0), 'perPage'];
        yield 'a page size above 100' => [new ListCustomers(perPage: 101), 'perPage'];
    }

    #[DataProvider('provideQueriesThatAreRefused')]
    public function test_a_query_that_breaks_the_constraints_is_a_validation_failure_naming_the_property(ListCustomers $query, string $property): void
    {
        $refusal = $this->refusal(fn () => $this->list($query));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame($property, $refusal->violations[0]->property);
    }

    private function list(ListCustomers $query): CustomerList
    {
        return $this->queries()->ask($query, CustomerList::class);
    }

    /**
     * @return list<string>
     */
    private function ids(ListCustomers $query): array
    {
        return array_map(static fn (CustomerView $view): string => $view->id, $this->list($query)->items);
    }
}
