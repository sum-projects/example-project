<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Sales\Contracts\Command\AdvanceDeal;
use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Sales\SalesTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ListDealsTest extends SalesTestCase
{
    private const string CUSTOMER = '0193a1b2-0000-7000-8000-0000000000c5';
    private const string OWNER = '0193a1b2-0000-7000-8000-0000000000a5';

    public function test_without_deals_the_list_is_empty_with_its_defaults(): void
    {
        $list = $this->list(new ListDeals());

        self::assertSame([], $list->items);
        self::assertSame(1, $list->page);
        self::assertSame(20, $list->perPage);
        self::assertSame(0, $list->total);
    }

    public function test_the_list_holds_the_deals_from_the_newest_to_the_oldest(): void
    {
        self::mockTime('2026-11-14T10:00:00Z');
        $old = $this->opened();
        self::mockTime('2026-11-14T11:00:00Z');
        $new = $this->opened();

        $list = $this->list(new ListDeals());

        self::assertSame([$new, $old], array_map(static fn (DealView $view): string => $view->id, $list->items));
        self::assertSame(2, $list->total);
    }

    public function test_the_list_is_filtered_by_stage(): void
    {
        $discovery = $this->opened();
        $proposal = $this->opened();
        $this->commands()->dispatch(new AdvanceDeal($proposal));

        self::assertSame([$discovery], $this->ids(new ListDeals(stage: 'discovery')));
        self::assertSame([$proposal], $this->ids(new ListDeals(stage: 'proposal')));
    }

    public function test_the_list_is_filtered_by_customer_and_by_owner(): void
    {
        $wanted = $this->opened(customerId: self::CUSTOMER, ownerId: self::OWNER);
        $this->opened(customerId: self::CUSTOMER);
        $this->opened(ownerId: self::OWNER);

        self::assertCount(2, $this->ids(new ListDeals(customerId: self::CUSTOMER)));
        self::assertCount(2, $this->ids(new ListDeals(ownerId: self::OWNER)));
        self::assertSame([$wanted], $this->ids(new ListDeals(customerId: self::CUSTOMER, ownerId: self::OWNER)));
    }

    public function test_the_pages_split_the_list_and_a_page_past_the_end_is_empty_with_the_total(): void
    {
        foreach (range(1, 3) as $n) {
            self::mockTime(\sprintf('2026-11-14T1%d:00:00Z', $n));
            $this->opened();
        }

        self::assertCount(2, $this->list(new ListDeals(perPage: 2))->items);
        self::assertCount(1, $this->list(new ListDeals(page: 2, perPage: 2))->items);
        $past = $this->list(new ListDeals(page: 3, perPage: 2));
        self::assertSame([], $past->items);
        self::assertSame(3, $past->total);
        self::assertSame(3, $past->page);
    }

    /**
     * @return iterable<string, array{ListDeals, string}>
     */
    public static function provideQueriesThatAreRefused(): iterable
    {
        yield 'an unknown stage' => [new ListDeals(stage: 'archived'), 'stage'];
        yield 'an empty stage' => [new ListDeals(stage: ''), 'stage'];
        yield 'a customer that is no uuid v7' => [new ListDeals(customerId: 'someone'), 'customerId'];
        yield 'an empty customer' => [new ListDeals(customerId: ''), 'customerId'];
        yield 'an owner that is no uuid v7' => [new ListDeals(ownerId: 'someone'), 'ownerId'];
        yield 'page zero' => [new ListDeals(page: 0), 'page'];
        yield 'a page size of zero' => [new ListDeals(perPage: 0), 'perPage'];
        yield 'a page size above 100' => [new ListDeals(perPage: 101), 'perPage'];
    }

    #[DataProvider('provideQueriesThatAreRefused')]
    public function test_a_query_that_breaks_the_constraints_is_a_validation_failure_naming_the_property(ListDeals $query, string $property): void
    {
        $refusal = $this->refusal(fn () => $this->list($query));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame($property, $refusal->violations[0]->property);
    }

    private function list(ListDeals $query): DealList
    {
        return $this->queries()->ask($query, DealList::class);
    }

    /**
     * @return list<string>
     */
    private function ids(ListDeals $query): array
    {
        return array_map(static fn (DealView $view): string => $view->id, $this->list($query)->items);
    }
}
