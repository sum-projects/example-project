<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use App\Sales\Domain\Deal;
use App\Sales\Infrastructure\Search\DealPageBeyondSearchWindow;
use App\Sales\Infrastructure\Search\DealSearchUnavailable;
use App\Sales\Infrastructure\Search\ElasticsearchDealListing;
use App\Tests\Support\OverridesEnvironment;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\StoresDealsAndProjectsThem;
use App\Tests\Support\Sales\TheDealsIndex;
use App\Tests\Support\SharedKernelTestCase;

final class ElasticsearchDealListingTest extends SharedKernelTestCase
{
    use DealListContract;
    use OverridesEnvironment;
    use RollsBackTransaction;
    use StoresDealsAndProjectsThem;
    use TheDealsIndex;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        $this->recreateTheDealsIndex();
    }

    protected function list(ListDeals $query): DealList
    {
        return $this->listing()->list($query);
    }

    protected function found(string $dealId): ?DealView
    {
        return $this->foundInPostgres($dealId);
    }

    protected function store(Deal $deal): void
    {
        $this->storeInPostgres($deal);
        $this->projectIntoTheIndex($deal->id->value);
    }

    public function test_the_list_reads_the_index_and_not_the_table(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery());
        $this->refreshTheDealsIndex();

        self::assertSame([], $this->list(new ListDeals())->items);
    }

    public function test_a_page_past_the_last_match_is_empty_and_has_the_total_even_beyond_the_search_window(): void
    {
        $this->fillTheIndexWithDealsOfNoOne(10_001);

        $list = $this->list(new ListDeals(page: 200, perPage: 100));

        self::assertSame([], $list->items);
        self::assertSame(200, $list->page);
        self::assertSame(100, $list->perPage);
        self::assertSame(10_001, $list->total);
    }

    public function test_a_page_with_matches_beyond_the_search_window_is_not_answered(): void
    {
        $this->fillTheIndexWithDealsOfNoOne(10_001);

        $this->expectException(DealPageBeyondSearchWindow::class);

        $this->list(new ListDeals(page: 101, perPage: 100));
    }

    public function test_the_total_counts_every_match_even_above_the_default_limit_of_tracked_hits(): void
    {
        $this->fillTheIndexWithDealsOfNoOne(10_001);

        self::assertSame(10_001, $this->list(new ListDeals(perPage: 1))->total);
    }

    public function test_a_list_while_the_alias_is_missing_is_a_recoverable_failure(): void
    {
        $this->elasticsearch()->indices()->delete(['index' => DealsIndex::ALIAS.'_v1']);

        $this->expectException(DealSearchUnavailable::class);

        $this->list(new ListDeals());
    }

    public function test_a_list_while_the_cluster_cannot_be_reached_is_a_recoverable_failure(): void
    {
        $this->pointAtClosedPort('ELASTICSEARCH_URL');
        self::ensureKernelShutdown();
        self::bootKernel();

        $this->expectException(DealSearchUnavailable::class);

        $this->list(new ListDeals());
    }

    private function listing(): ElasticsearchDealListing
    {
        $listing = $this->service('tests.elasticsearch_deal_listing');
        self::assertInstanceOf(ElasticsearchDealListing::class, $listing);

        return $listing;
    }
}
