<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use App\Sales\Domain\Deal;
use App\Sales\Domain\DealStage;
use App\Sales\Infrastructure\Persistence\DoctrineDealRepository;
use App\Sales\Infrastructure\ReadModel\DbalDealReadModel;
use App\Shared\Domain\Currency;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealBuilder;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class DbalDealReadModelTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    private const string FIRST_CUSTOMER = '0193a1b2-0000-7000-8000-0000000000c1';
    private const string SECOND_CUSTOMER = '0193a1b2-0000-7000-8000-0000000000c2';
    private const string FIRST_OWNER = '0193a1b2-0000-7000-8000-0000000000a1';
    private const string SECOND_OWNER = '0193a1b2-0000-7000-8000-0000000000a2';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    public function test_an_open_deal_is_mapped_field_by_field(): void
    {
        $this->store(DealMother::inDiscovery());

        self::assertEquals(new DealView(
            id: DealMother::ID,
            customerId: DealMother::CUSTOMER_ID,
            leadId: DealMother::LEAD_ID,
            title: 'Example Ltd - initial deal',
            valueAmount: 150000,
            valueCurrency: 'EUR',
            stage: 'discovery',
            ownerId: DealMother::OWNER_ID,
            lossReason: null,
            createdAt: '2026-11-14T14:00:01Z',
            updatedAt: '2026-11-14T14:00:01Z',
            closedAt: null,
        ), $this->readModel()->find(DealMother::ID));
    }

    public function test_a_lost_deal_shows_its_reason_and_the_moment_it_closed(): void
    {
        $this->store(DealMother::lost());

        $view = $this->readModel()->find(DealMother::ID);

        self::assertSame('lost', $view?->stage);
        self::assertSame(DealMother::LOSS_REASON, $view->lossReason);
        self::assertSame(DealMother::CLOSED_AT, $view->closedAt);
        self::assertSame(DealMother::CLOSED_AT, $view->updatedAt);
        self::assertSame(DealMother::OPENED_AT, $view->createdAt);
    }

    public function test_a_won_deal_shows_the_moment_it_closed_and_no_reason(): void
    {
        $this->store(DealMother::won());

        $view = $this->readModel()->find(DealMother::ID);

        self::assertSame('won', $view?->stage);
        self::assertNull($view->lossReason);
        self::assertSame(DealMother::CLOSED_AT, $view->closedAt);
    }

    public function test_a_deal_in_negotiation_is_still_open(): void
    {
        $this->store(DealMother::inNegotiation());

        $view = $this->readModel()->find(DealMother::ID);

        self::assertSame('negotiation', $view?->stage);
        self::assertNull($view->closedAt);
        self::assertSame(DealMother::NEGOTIATION_AT, $view->updatedAt);
    }

    public function test_the_value_is_an_integer_amount_and_a_currency_code(): void
    {
        $this->store(DealBuilder::aDeal()->withValue(9_876_543_210, Currency::PLN)->build());

        $view = $this->readModel()->find(DealMother::ID);

        self::assertSame(9_876_543_210, $view?->valueAmount);
        self::assertSame('PLN', $view->valueCurrency);
    }

    public function test_a_deal_nobody_stored_is_not_found(): void
    {
        $this->store(DealMother::inDiscovery());

        self::assertNull($this->readModel()->find('0193a1b2-0000-7000-8000-0000000000ff'));
    }

    public function test_the_times_are_in_utc_whatever_the_zone_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $this->store(DealBuilder::aDeal()->openedAt('2026-11-14T23:30:00+00:00')->build());
        $this->connection()->executeStatement("SET TIME ZONE 'America/Los_Angeles'");

        self::assertSame('2026-11-14T23:30:00Z', $this->readModel()->find(DealMother::ID)?->createdAt);
        self::assertSame('2026-11-14T23:30:00Z', $this->readModel()->list(new ListDeals())->items[0]->updatedAt);
    }

    public function test_an_empty_table_is_an_empty_list_with_a_total_of_zero(): void
    {
        $list = $this->readModel()->list(new ListDeals());

        self::assertSame([], $list->items);
        self::assertSame(1, $list->page);
        self::assertSame(20, $list->perPage);
        self::assertSame(0, $list->total);
    }

    public function test_the_list_items_are_mapped_like_a_single_deal(): void
    {
        $this->store(DealMother::lost());

        self::assertEquals([$this->readModel()->find(DealMother::ID)], $this->readModel()->list(new ListDeals())->items);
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

        $list = $this->readModel()->list(new ListDeals(stage: 'discovery', perPage: 1));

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

        $list = $this->readModel()->list(new ListDeals(page: 2, perPage: 2));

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

        $list = $this->readModel()->list(new ListDeals(page: 9));

        self::assertSame([], $list->items);
        self::assertSame(9, $list->page);
        self::assertSame(3, $list->total);
    }

    public function test_a_filter_that_matches_nothing_is_an_empty_list_with_a_total_of_zero(): void
    {
        $this->store(DealMother::inDiscovery());

        $list = $this->readModel()->list(new ListDeals(stage: 'won'));

        self::assertSame([], $list->items);
        self::assertSame(0, $list->total);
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
        return array_map(static fn (DealView $view): string => explode(' - ', $view->title)[0], $this->readModel()->list($query)->items);
    }

    private function store(Deal $deal): void
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        new DoctrineDealRepository($manager, $this->connection())->save($deal);
        $manager->flush();
        $manager->clear();
    }

    private function readModel(): DbalDealReadModel
    {
        return new DbalDealReadModel($this->connection());
    }
}
