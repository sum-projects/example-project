<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use App\Sales\Domain\Deal;
use App\Sales\Domain\DealStage;
use App\Tests\Support\Sales\DealBuilder;
use App\Tests\Support\Sales\DealMother;
use Doctrine\DBAL\Connection;

trait DealListContract
{
    private const string FIRST_CUSTOMER = '0193a1b2-0000-7000-8000-0000000000c1';
    private const string SECOND_CUSTOMER = '0193a1b2-0000-7000-8000-0000000000c2';
    private const string FIRST_OWNER = '0193a1b2-0000-7000-8000-0000000000a1';
    private const string SECOND_OWNER = '0193a1b2-0000-7000-8000-0000000000a2';

    abstract protected function connection(): Connection;

    abstract protected function store(Deal $deal): void;

    abstract protected function list(ListDeals $query): DealList;

    abstract protected function found(string $dealId): ?DealView;

    public function test_an_empty_table_is_an_empty_list_with_a_total_of_zero(): void
    {
        $list = $this->list(new ListDeals());

        self::assertSame([], $list->items);
        self::assertSame(1, $list->page);
        self::assertSame(20, $list->perPage);
        self::assertSame(0, $list->total);
    }

    public function test_the_list_items_are_mapped_like_a_single_deal(): void
    {
        $this->store(DealMother::lost());

        self::assertEquals([$this->found(DealMother::ID)], $this->list(new ListDeals())->items);
    }

    public function test_without_a_filter_the_list_has_deals_of_every_stage(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['newest', 'lost', 'middle', 'oldest'], $this->titles(new ListDeals()));
    }

    public function test_the_list_is_filtered_by_stage(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['lost'], $this->titles(new ListDeals(stage: 'lost')));
        self::assertSame(['middle'], $this->titles(new ListDeals(stage: 'proposal')));
        self::assertSame(['newest', 'oldest'], $this->titles(new ListDeals(stage: 'discovery')));
        self::assertSame([], $this->titles(new ListDeals(stage: 'won')));
    }

    public function test_the_list_is_filtered_by_customer(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['newest', 'oldest'], $this->titles(new ListDeals(customerId: self::SECOND_CUSTOMER)));
        self::assertSame(['lost', 'middle'], $this->titles(new ListDeals(customerId: self::FIRST_CUSTOMER)));
    }

    public function test_the_list_is_filtered_by_owner(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['lost', 'oldest'], $this->titles(new ListDeals(ownerId: self::SECOND_OWNER)));
        self::assertSame(['newest', 'middle'], $this->titles(new ListDeals(ownerId: self::FIRST_OWNER)));
    }

    public function test_the_filters_are_combined_with_and(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['oldest'], $this->titles(new ListDeals(stage: 'discovery', customerId: self::SECOND_CUSTOMER, ownerId: self::SECOND_OWNER)));
        self::assertSame([], $this->titles(new ListDeals(stage: 'lost', customerId: self::SECOND_CUSTOMER)));
    }

    public function test_the_total_counts_the_deals_that_match_and_not_those_of_the_page(): void
    {
        $this->storeOneOfEach();

        $list = $this->list(new ListDeals(stage: 'discovery', perPage: 1));

        self::assertCount(1, $list->items);
        self::assertSame(2, $list->total);
    }

    public function test_the_list_runs_from_the_newest_deal_to_the_oldest(): void
    {
        $this->store($this->dealOf('0193a1b2-0000-7000-8000-0000000000d1', 'oldest', '2026-11-14T10:00:00Z'));
        $this->store($this->dealOf('0193a1b2-0000-7000-8000-0000000000d2', 'newest', '2026-11-14T12:00:00Z'));
        $this->store($this->dealOf('0193a1b2-0000-7000-8000-0000000000d3', 'middle', '2026-11-14T11:00:00Z'));

        self::assertSame(['newest', 'middle', 'oldest'], $this->titles(new ListDeals()));
    }

    public function test_the_order_does_not_change_between_pages_of_deals_of_one_second(): void
    {
        foreach (range(1, 5) as $n) {
            $this->store($this->dealOf(\sprintf('0193a1b2-0000-7000-8000-00000000000%d', $n), (string) $n, DealMother::OPENED_AT));
        }

        $seen = [
            ...$this->titles(new ListDeals(page: 1, perPage: 2)),
            ...$this->titles(new ListDeals(page: 2, perPage: 2)),
            ...$this->titles(new ListDeals(page: 3, perPage: 2)),
        ];

        self::assertSame(['5', '4', '3', '2', '1'], $seen);
    }

    public function test_a_page_carries_its_number_its_size_and_the_total(): void
    {
        foreach (range(1, 5) as $n) {
            $this->store($this->dealOf(\sprintf('0193a1b2-0000-7000-8000-00000000000%d', $n), (string) $n, '2026-11-14T1'.$n.':00:00Z'));
        }

        $list = $this->list(new ListDeals(page: 2, perPage: 2));

        self::assertSame(['3', '2'], array_map(static fn (DealView $view): string => explode(' - ', $view->title)[0], $list->items));
        self::assertSame(2, $list->page);
        self::assertSame(2, $list->perPage);
        self::assertSame(5, $list->total);
    }

    public function test_a_page_past_the_end_is_empty_and_still_has_the_total(): void
    {
        foreach (range(1, 3) as $n) {
            $this->store($this->dealOf(\sprintf('0193a1b2-0000-7000-8000-00000000000%d', $n), (string) $n, DealMother::OPENED_AT));
        }

        $list = $this->list(new ListDeals(page: 9));

        self::assertSame([], $list->items);
        self::assertSame(9, $list->page);
        self::assertSame(3, $list->total);
    }

    public function test_a_filter_that_matches_nothing_is_an_empty_list_with_a_total_of_zero(): void
    {
        $this->store(DealMother::inDiscovery());

        $list = $this->list(new ListDeals(stage: 'won'));

        self::assertSame([], $list->items);
        self::assertSame(0, $list->total);
    }

    public function test_the_times_of_the_items_are_in_utc_whatever_the_zone_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $this->store(DealBuilder::aDeal()->openedAt('2026-11-14T23:30:00+00:00')->build());
        $this->connection()->executeStatement("SET TIME ZONE 'America/Los_Angeles'");

        self::assertSame('2026-11-14T23:30:00Z', $this->list(new ListDeals())->items[0]->updatedAt);
    }

    public function test_the_customer_filter_matches_an_identifier_written_in_upper_case(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['newest', 'oldest'], $this->titles(new ListDeals(customerId: strtoupper(self::SECOND_CUSTOMER))));
    }

    public function test_the_owner_filter_matches_an_identifier_written_in_upper_case(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['lost', 'oldest'], $this->titles(new ListDeals(ownerId: strtoupper(self::SECOND_OWNER))));
    }

    public function test_every_item_equals_the_deal_read_by_its_identifier_field_by_field(): void
    {
        $this->store(DealMother::won('0193a1b2-0000-7000-8000-0000000000d1'));
        $this->store(DealMother::lost('0193a1b2-0000-7000-8000-0000000000d2'));
        $this->store(DealMother::inDiscovery('0193a1b2-0000-7000-8000-0000000000d3'));

        foreach ($this->list(new ListDeals())->items as $item) {
            self::assertEquals($this->found($item->id), $item);
        }

        self::assertCount(3, $this->list(new ListDeals())->items);
    }

    private function storeOneOfEach(): void
    {
        $this->store($this->dealOf('0193a1b2-0000-7000-8000-0000000000d1', 'oldest', '2026-11-14T10:00:00Z', self::SECOND_CUSTOMER, self::SECOND_OWNER));
        $this->store($this->dealOf('0193a1b2-0000-7000-8000-0000000000d2', 'middle', '2026-11-14T11:00:00Z', self::FIRST_CUSTOMER, self::FIRST_OWNER, DealStage::Proposal));
        $this->store($this->dealOf('0193a1b2-0000-7000-8000-0000000000d3', 'lost', '2026-11-14T11:30:00Z', self::FIRST_CUSTOMER, self::SECOND_OWNER, DealStage::Lost));
        $this->store($this->dealOf('0193a1b2-0000-7000-8000-0000000000d4', 'newest', '2026-11-14T12:00:00Z', self::SECOND_CUSTOMER, self::FIRST_OWNER));
    }

    private function dealOf(
        string $id,
        string $name,
        string $openedAt,
        string $customerId = self::FIRST_CUSTOMER,
        string $ownerId = self::FIRST_OWNER,
        DealStage $stage = DealStage::Discovery,
    ): Deal {
        return DealBuilder::aDeal()
            ->withId($id)
            ->withTitle($name.' - initial deal')
            ->withCustomerId($customerId)
            ->withOwnerId($ownerId)
            ->inStage($stage)
            ->openedAt($openedAt)
            ->build();
    }

    /**
     * @return list<string>
     */
    private function titles(ListDeals $query): array
    {
        return array_map(static fn (DealView $view): string => explode(' - ', $view->title)[0], $this->list($query)->items);
    }
}
