<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Application\Projection\DealDocuments;
use App\Sales\Infrastructure\Search\DealDocumentRefused;
use App\Sales\Infrastructure\Search\DealIndex;
use App\Sales\Infrastructure\Search\DealIndexNotAsCreated;
use App\Sales\Infrastructure\Search\ElasticsearchDealSearchIndex;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexState;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealDocumentMother;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\InMemoryDealDocuments;
use App\Tests\Support\Sales\StoresDealsAndProjectsThem;
use App\Tests\Support\Sales\TheDealsIndex;
use App\Tests\Support\SharedKernelTestCase;
use Closure;
use Elastic\Elasticsearch\Client;
use Override;
use RuntimeException;

final class ElasticsearchDealIndexMaintenanceTest extends SharedKernelTestCase
{
    use RollsBackTransaction;
    use StoresDealsAndProjectsThem;
    use TheDealsIndex;

    private const string REBUILD_MOMENT = '2026-12-12T10:00:00Z';
    private const string NAME_OF_THE_REBUILT_INDEX = DealsIndex::ALIAS.'_v1_20261212100000';
    private const string FIRST_DEAL = '0193a1b2-0000-7000-8000-0000000000d1';
    private const string SECOND_DEAL = '0193a1b2-0000-7000-8000-0000000000d2';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        $this->recreateTheDealsIndex();
    }

    public function test_creating_the_index_fills_it_with_the_deals_of_the_table_and_reports_how_many(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery(self::FIRST_DEAL));
        $this->storeInPostgres(DealMother::lost(self::SECOND_DEAL));
        $this->deleteTheDealsIndexes();

        $outcome = $this->indexOver($this->documentsOfTheTable())->setUp();
        $this->refreshTheDealsIndex();

        self::assertSame(SearchIndexState::Created, $outcome->state);
        self::assertSame(2, $outcome->filled);
        self::assertSame(2, self::at(self::answer($this->elasticsearch()->count(['index' => DealsIndex::ALIAS])), 'count'));
    }

    public function test_a_second_setup_reports_the_index_up_to_date_and_fills_nothing(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery(self::FIRST_DEAL));
        $this->deleteTheDealsIndexes();
        $index = $this->indexOver($this->documentsOfTheTable());
        $index->setUp();

        $outcome = $index->setUp();

        self::assertSame(SearchIndexState::UpToDate, $outcome->state);
        self::assertSame(0, $outcome->filled);
    }

    public function test_a_fill_that_fails_leaves_no_index_behind(): void
    {
        $this->deleteTheDealsIndexes();
        $source = new class implements DealDocuments {
            #[Override]
            public function find(string $dealId): ?DealDocument
            {
                return null;
            }

            #[Override]
            public function all(): iterable
            {
                throw new RuntimeException('The table cannot be read.');
            }
        };

        try {
            $this->indexOver($source)->setUp();
            self::fail('The setup should have failed.');
        } catch (RuntimeException $failure) {
            self::assertSame('The table cannot be read.', $failure->getMessage());
        }

        self::assertSame([], $this->theDealsIndexes());
        self::assertFalse(self::confirmed($this->elasticsearch()->indices()->existsAlias(['name' => DealsIndex::ALIAS])));
    }

    public function test_a_fill_that_the_index_refuses_leaves_no_index_behind(): void
    {
        $this->deleteTheDealsIndexes();
        $broken = new DealDocument(self::FIRST_DEAL, DealMother::CUSTOMER_ID, DealMother::LEAD_ID, 'T', 1, 'EUR', 'discovery', DealMother::OWNER_ID, null, 'not a date', DealMother::OPENED_AT, null, 1);

        $this->expectException(DealDocumentRefused::class);

        try {
            $this->indexOver(new InMemoryDealDocuments($broken))->setUp();
        } finally {
            self::assertSame([], $this->theDealsIndexes());
            self::assertFalse(self::confirmed($this->elasticsearch()->indices()->existsAlias(['name' => DealsIndex::ALIAS])));
        }
    }

    public function test_an_index_that_exists_without_the_alias_gets_the_alias_and_is_filled(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery(self::FIRST_DEAL));
        $this->deleteTheDealsIndexes();
        $this->elasticsearch()->indices()->create(['index' => DealsIndex::ALIAS.'_v1', 'body' => $this->definition()]);

        $outcome = $this->indexOver($this->documentsOfTheTable())->setUp();
        $this->refreshTheDealsIndex();

        self::assertSame(SearchIndexState::Created, $outcome->state);
        self::assertSame(1, $outcome->filled);
        self::assertSame([DealsIndex::ALIAS.'_v1'], $this->aliasTargets());
        self::assertSame(1, self::at(self::answer($this->elasticsearch()->count(['index' => DealsIndex::ALIAS])), 'count'));
    }

    public function test_an_index_without_the_alias_that_holds_only_some_of_the_deals_ends_complete_and_aliased(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery(self::FIRST_DEAL));
        $this->storeInPostgres(DealMother::lost(self::SECOND_DEAL));
        $this->deleteTheDealsIndexes();
        $this->elasticsearch()->indices()->create(['index' => DealsIndex::ALIAS.'_v1', 'body' => $this->definition()]);
        $documents = $this->documentsOfTheTable()->find(self::FIRST_DEAL);
        self::assertNotNull($documents);
        $this->elasticsearch()->index(['index' => DealsIndex::ALIAS.'_v1', 'id' => $documents->id, 'version' => $documents->version, 'version_type' => 'external', 'body' => DealIndex::source($documents)]);

        $outcome = $this->indexOver($this->documentsOfTheTable())->setUp();
        $this->refreshTheDealsIndex();

        self::assertSame(SearchIndexState::Created, $outcome->state);
        self::assertSame([DealsIndex::ALIAS.'_v1'], $this->aliasTargets());
        self::assertSame(2, self::at(self::answer($this->elasticsearch()->count(['index' => DealsIndex::ALIAS])), 'count'));
    }

    public function test_the_alias_does_not_exist_while_the_index_is_being_filled(): void
    {
        $this->deleteTheDealsIndexes();
        $client = $this->elasticsearch();
        $aliasExistedWhileFilling = null;
        $source = $this->sourceThatRuns(static function () use ($client, &$aliasExistedWhileFilling): void {
            $aliasExistedWhileFilling = self::confirmed($client->indices()->existsAlias(['name' => DealsIndex::ALIAS]));
        });

        $this->indexOver($source)->setUp();

        self::assertFalse($aliasExistedWhileFilling, 'Until the fill is complete the list falls back to PostgreSQL.');
        self::assertSame([DealsIndex::ALIAS.'_v1'], $this->aliasTargets());
    }

    public function test_a_rebuild_whose_new_index_lost_its_mapping_before_the_swap_fails_deletes_it_and_keeps_the_alias_where_it_was(): void
    {
        $this->indexOver(new InMemoryDealDocuments())->put(DealDocumentMother::inDiscovery());
        $targets = $this->aliasTargets();
        $client = $this->elasticsearch();
        $source = $this->sourceThatRuns(static function () use ($client): void {
            $client->indices()->delete(['index' => self::NAME_OF_THE_REBUILT_INDEX]);
            $client->indices()->create(['index' => self::NAME_OF_THE_REBUILT_INDEX]);
        });

        try {
            $this->indexOver($source)->rebuild($source, false);
            self::fail('The rebuild should have failed.');
        } catch (DealIndexNotAsCreated) {
        }

        self::assertSame($targets, $this->aliasTargets());
        self::assertSame($targets, $this->theDealsIndexes());
    }

    public function test_the_swap_removes_every_index_the_alias_points_to_at_that_moment_including_one_added_during_the_fill(): void
    {
        $client = $this->elasticsearch();
        $addedDuringTheFill = DealsIndex::ALIAS.'_v1_20200101000000';
        $source = $this->sourceThatRuns(static function () use ($client, $addedDuringTheFill): void {
            $client->indices()->create(['index' => $addedDuringTheFill, 'body' => ['aliases' => [DealsIndex::ALIAS => ['is_write_index' => false]]]]);
        });

        $this->indexOver($source)->rebuild($source, false);

        self::assertSame([self::NAME_OF_THE_REBUILT_INDEX], $this->aliasTargets());
        self::assertSame([self::NAME_OF_THE_REBUILT_INDEX], $this->theDealsIndexes());
    }

    private function sourceThatRuns(Closure $beforeTheFirstDocument): DealDocuments
    {
        return new class($beforeTheFirstDocument) implements DealDocuments {
            private int $reads = 0;

            public function __construct(private readonly Closure $beforeTheFirstDocument)
            {
            }

            #[Override]
            public function find(string $dealId): ?DealDocument
            {
                return null;
            }

            #[Override]
            public function all(): iterable
            {
                if (0 === $this->reads++) {
                    ($this->beforeTheFirstDocument)();
                }

                yield DealDocumentMother::inDiscovery();
            }
        };
    }

    private function indexOver(DealDocuments $documents): ElasticsearchDealSearchIndex
    {
        $client = $this->service(Client::class);
        $maintenance = $this->service('tests.elasticsearch_maintenance_client');
        self::assertInstanceOf(Client::class, $client);
        self::assertInstanceOf(Client::class, $maintenance);

        return new ElasticsearchDealSearchIndex($client, $maintenance, new DealIndex(DealsIndex::ALIAS), new FixedClock(self::REBUILD_MOMENT), $documents);
    }

    private function documentsOfTheTable(): DealDocuments
    {
        $documents = $this->service('tests.dbal_deal_documents');
        self::assertInstanceOf(DealDocuments::class, $documents);

        return $documents;
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        return new DealIndex(DealsIndex::ALIAS)->definition();
    }

    private function deleteTheDealsIndexes(): void
    {
        foreach ($this->theDealsIndexes() as $index) {
            $this->elasticsearch()->indices()->delete(['index' => $index]);
        }
    }

    /**
     * @return list<string>
     */
    private function theDealsIndexes(): array
    {
        $indexes = array_map(strval(...), array_keys(self::answer($this->elasticsearch()->indices()->get(['index' => DealsIndex::ALIAS.'*', 'allow_no_indices' => true]))));
        sort($indexes);

        return $indexes;
    }

    /**
     * @return list<string>
     */
    private function aliasTargets(): array
    {
        return array_map(strval(...), array_keys(self::answer($this->elasticsearch()->indices()->getAlias(['name' => DealsIndex::ALIAS]))));
    }
}
