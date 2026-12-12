<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Contracts\Query\ListDeals;
use App\Sales\Infrastructure\Search\SearchFirstDealReadModel;
use App\Tests\Support\Logging\CapturedLogs;
use App\Tests\Support\OverridesEnvironment;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\StoresDealsAndProjectsThem;
use App\Tests\Support\Sales\TheDealsIndex;
use App\Tests\Support\SharedKernelTestCase;
use Monolog\Level;

final class SearchFirstDealReadModelTest extends SharedKernelTestCase
{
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

    public function test_the_list_is_read_from_the_index_while_it_answers(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery());
        $this->refreshTheDealsIndex();

        self::assertSame([], $this->readModel()->list(new ListDeals())->items);
        self::assertSame([], $this->warnings());
    }

    public function test_the_list_is_read_from_postgresql_while_the_alias_is_missing_and_a_warning_is_logged(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery());
        $this->elasticsearch()->indices()->delete(['index' => DealsIndex::ALIAS.'_v1']);

        $list = $this->readModel()->list(new ListDeals());

        self::assertSame([DealMother::ID], array_map(static fn ($view): string => $view->id, $list->items));
        self::assertSame(1, $list->total);
        self::assertCount(1, $this->warnings());
    }

    public function test_the_list_is_read_from_postgresql_while_the_cluster_cannot_be_reached_and_a_warning_is_logged(): void
    {
        $this->pointAtClosedPort('ELASTICSEARCH_URL');
        self::ensureKernelShutdown();
        self::bootKernel();
        $this->beginRollbackTransaction();
        $this->storeInPostgres(DealMother::inDiscovery());

        $list = $this->readModel()->list(new ListDeals());

        self::assertSame(1, $list->total);
        self::assertCount(1, $this->warnings());
    }

    public function test_a_page_past_the_last_match_is_empty_with_the_total_of_the_index_beyond_the_search_window(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery());
        $this->fillTheIndexWithDealsOfNoOne(10_001);

        $list = $this->readModel()->list(new ListDeals(page: 200, perPage: 100));

        self::assertSame([], $list->items);
        self::assertSame(10_001, $list->total);
        self::assertSame([], $this->warnings());
    }

    public function test_a_page_inside_the_data_and_beyond_the_search_window_is_read_from_postgresql_and_a_warning_is_logged(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery());
        $this->fillTheIndexWithDealsOfNoOne(10_001);

        $list = $this->readModel()->list(new ListDeals(page: 101, perPage: 100));

        self::assertSame([], $list->items);
        self::assertSame(1, $list->total, 'The total is the one of PostgreSQL.');
        self::assertCount(1, $this->warnings());
    }

    public function test_a_deal_is_found_in_postgresql_while_the_cluster_cannot_be_reached(): void
    {
        $this->pointAtClosedPort('ELASTICSEARCH_URL');
        self::ensureKernelShutdown();
        self::bootKernel();
        $this->beginRollbackTransaction();
        $this->storeInPostgres(DealMother::inDiscovery());

        self::assertSame(DealMother::ID, $this->readModel()->find(DealMother::ID)?->id);
        self::assertSame([], $this->warnings());
    }

    private function readModel(): SearchFirstDealReadModel
    {
        $readModel = $this->service('tests.search_first_deal_read_model');
        self::assertInstanceOf(SearchFirstDealReadModel::class, $readModel);

        return $readModel;
    }

    /**
     * @return list<mixed>
     */
    private function warnings(): array
    {
        $logs = $this->service(CapturedLogs::class);
        self::assertInstanceOf(CapturedLogs::class, $logs);

        return array_values(array_filter($logs->getRecords(), static fn ($record): bool => Level::Warning === $record->level));
    }
}
