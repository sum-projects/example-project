<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Application\Projection\DealDocuments;
use App\Sales\Application\Projection\DealSearchIndex;
use App\Sales\Infrastructure\Search\DealDocumentRefused;
use App\Sales\Infrastructure\Search\DealIndexRebuildUnfinished;
use App\Sales\Infrastructure\Search\DealSearchUnavailable;
use App\Sales\Infrastructure\Search\ElasticsearchDealSearchIndex;
use App\Tests\Support\OverridesEnvironment;
use App\Tests\Support\Sales\DealDocumentMother;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\InMemoryDealDocuments;
use App\Tests\Support\Sales\TheDealsIndex;
use App\Tests\Support\SharedKernelTestCase;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Override;

final class ElasticsearchDealSearchIndexTest extends SharedKernelTestCase
{
    use DealSearchIndexContract;
    use OverridesEnvironment;
    use TheDealsIndex;

    private const string OLD_REBUILD = DealsIndex::ALIAS.'_v1_20200101000000';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->recreateTheDealsIndex();
    }

    protected function index(): DealSearchIndex
    {
        return $this->adapter();
    }

    protected function held(string $dealId): ?DealDocument
    {
        try {
            $hit = self::answer($this->elasticsearch()->get(['index' => DealsIndex::ALIAS, 'id' => $dealId]));
        } catch (ClientResponseException $notFound) {
            self::assertSame(404, $notFound->getCode());

            return null;
        }

        $source = self::at($hit, '_source');
        self::assertIsArray($source);

        return new DealDocument(
            self::textOf($source, 'id'),
            self::textOf($source, 'customerId'),
            self::textOf($source, 'leadId'),
            self::textOf($source, 'title'),
            self::integerOf($source, 'valueAmount'),
            self::textOf($source, 'valueCurrency'),
            self::textOf($source, 'stage'),
            self::textOf($source, 'ownerId'),
            null === $source['lossReason'] ? null : self::textOf($source, 'lossReason'),
            self::textOf($source, 'createdAt'),
            self::textOf($source, 'updatedAt'),
            null === $source['closedAt'] ? null : self::textOf($source, 'closedAt'),
            self::integerOf($hit, '_version'),
        );
    }

    public function test_a_write_while_the_alias_is_missing_is_a_recoverable_failure_and_creates_no_index(): void
    {
        $this->deleteTheDealsIndexes();

        try {
            $this->adapter()->put(DealDocumentMother::inDiscovery());
            self::fail('The write should have been refused.');
        } catch (DealSearchUnavailable) {
        }

        self::assertSame([], $this->theDealsIndexes(), 'A write creates no index.');
    }

    public function test_a_write_while_the_cluster_cannot_be_reached_is_a_recoverable_failure(): void
    {
        $this->pointAtClosedPort('ELASTICSEARCH_URL');
        self::ensureKernelShutdown();
        self::bootKernel();

        $this->expectException(DealSearchUnavailable::class);

        $this->adapter()->put(DealDocumentMother::inDiscovery());
    }

    public function test_a_document_the_mapping_cannot_hold_is_refused_with_its_status_and_error_type_and_without_its_content(): void
    {
        $document = new DealDocument(
            DealDocumentMother::inDiscovery()->id,
            DealDocumentMother::inDiscovery()->customerId,
            DealDocumentMother::inDiscovery()->leadId,
            'Ada Nowak secret title',
            150000,
            'EUR',
            'discovery',
            DealDocumentMother::inDiscovery()->ownerId,
            null,
            'not a date',
            '2026-11-14T14:00:01Z',
            null,
            1,
        );

        try {
            $this->adapter()->put($document);
            self::fail('The document should have been refused.');
        } catch (DealDocumentRefused $refused) {
            self::assertSame(400, $refused->status);
            self::assertStringNotContainsString('Ada Nowak', $refused->getMessage());
            self::assertStringNotContainsString('not a date', $refused->getMessage());
        }
    }

    public function test_the_mapping_refuses_a_field_it_does_not_know(): void
    {
        try {
            $this->elasticsearch()->index(['index' => DealsIndex::ALIAS, 'id' => 'unknown-field', 'body' => ['unknownField' => 1]]);
            self::fail('The mapping should have refused the field.');
        } catch (ClientResponseException $refused) {
            self::assertSame(400, $refused->getCode());
            self::assertStringContainsString('strict_dynamic_mapping_exception', (string) $refused->getResponse()->getBody());
        }
    }

    public function test_the_setup_creates_one_index_behind_the_alias_and_repeating_it_creates_nothing_more(): void
    {
        $this->deleteTheDealsIndexes();

        $first = $this->console('shared:search:setup');
        $created = $this->theDealsIndexes();
        $second = $this->console('shared:search:setup');

        self::assertSame([DealsIndex::ALIAS.'_v1'], $created);
        self::assertSame($created, $this->theDealsIndexes());
        self::assertSame($created, $this->aliasTargets());
        self::assertStringContainsString(DealsIndex::ALIAS.': created', $first->getDisplay());
        self::assertStringContainsString(DealsIndex::ALIAS.': up to date', $second->getDisplay());
    }

    public function test_the_setup_does_not_touch_the_documents_of_an_index_that_is_up_to_date(): void
    {
        $this->adapter()->put(DealDocumentMother::inDiscovery());

        $this->console('shared:search:setup');

        self::assertEquals(DealDocumentMother::inDiscovery(), $this->held(DealDocumentMother::inDiscovery()->id));
    }

    public function test_the_setup_reports_an_index_whose_mapping_is_older_than_the_code_and_leaves_it_alone(): void
    {
        $this->deleteTheDealsIndexes();
        $this->elasticsearch()->indices()->create([
            'index' => DealsIndex::ALIAS.'_v1',
            'body' => ['aliases' => [DealsIndex::ALIAS => ['is_write_index' => true]], 'mappings' => ['_meta' => ['mapping_version' => 0]]],
        ]);

        $display = $this->console('shared:search:setup')->getDisplay();

        self::assertStringContainsString(DealsIndex::ALIAS.': outdated', $display);
        self::assertSame([DealsIndex::ALIAS.'_v1'], $this->theDealsIndexes());
    }

    public function test_the_index_is_created_with_the_mapping_of_the_code(): void
    {
        $indexes = self::answer($this->elasticsearch()->indices()->get(['index' => DealsIndex::ALIAS]));
        $index = self::at($indexes, DealsIndex::ALIAS.'_v1');
        self::assertIsArray($index);

        self::assertSame('strict', self::at($index, 'mappings', 'dynamic'));
        self::assertSame('1', self::scalarText(self::at($index, 'mappings', '_meta', 'mapping_version')));
        self::assertSame('1', self::scalarText(self::at($index, 'settings', 'index', 'number_of_shards')));
        self::assertSame('10000', self::scalarText(self::at($index, 'settings', 'index', 'max_result_window')));
        self::assertSame('lowercase_keyword', self::at($index, 'mappings', 'properties', 'customerId', 'normalizer'));
        self::assertSame('keyword', self::at($index, 'mappings', 'properties', 'stage', 'type'));
        self::assertSame('date', self::at($index, 'mappings', 'properties', 'createdAt', 'type'));
    }

    public function test_a_rebuild_moves_the_alias_to_a_new_index_and_deletes_the_old_one(): void
    {
        $oldIndex = $this->aliasTargets();

        $count = $this->adapter()->rebuild(new InMemoryDealDocuments(DealDocumentMother::inDiscovery()), false);

        $targets = $this->aliasTargets();
        self::assertSame(1, $count);
        self::assertCount(1, $targets);
        self::assertNotSame($oldIndex, $targets);
        self::assertMatchesRegularExpression('/^'.DealsIndex::ALIAS.'_v1_\d{14}$/', $targets[0]);
        self::assertSame($targets, $this->theDealsIndexes(), 'The old index is gone.');
    }

    public function test_a_rebuild_brings_in_a_change_that_the_worker_wrote_to_the_old_index_while_the_new_one_was_filled(): void
    {
        $adapter = $this->adapter();
        $adapter->put(DealDocumentMother::inDiscovery());
        $source = new class($adapter) implements DealDocuments {
            private int $reads = 0;

            public function __construct(private readonly DealSearchIndex $index)
            {
            }

            #[Override]
            public function all(): iterable
            {
                ++$this->reads;

                if (1 === $this->reads) {
                    yield DealDocumentMother::inDiscovery();
                    $this->index->put(DealDocumentMother::inProposal());

                    return;
                }

                yield DealDocumentMother::inProposal();
            }

            #[Override]
            public function find(string $dealId): ?DealDocument
            {
                return null;
            }
        };

        $adapter->rebuild($source, false);

        self::assertEquals(DealDocumentMother::inProposal(), $this->held(DealDocumentMother::inProposal()->id));
    }

    public function test_a_rebuild_creates_the_alias_when_there_is_none(): void
    {
        $this->deleteTheDealsIndexes();

        $this->adapter()->rebuild(new InMemoryDealDocuments(DealDocumentMother::inDiscovery()), false);

        self::assertCount(1, $this->aliasTargets());
        self::assertEquals(DealDocumentMother::inDiscovery(), $this->held(DealDocumentMother::inDiscovery()->id));
    }

    public function test_a_rebuild_refuses_to_start_over_an_index_the_alias_does_not_point_to_and_changes_nothing(): void
    {
        $this->adapter()->put(DealDocumentMother::inDiscovery());
        $this->elasticsearch()->indices()->create(['index' => self::OLD_REBUILD]);
        $indexes = $this->theDealsIndexes();

        try {
            $this->adapter()->rebuild(new InMemoryDealDocuments(DealDocumentMother::inProposal()), false);
            self::fail('The rebuild should have been refused.');
        } catch (DealIndexRebuildUnfinished) {
        }

        self::assertSame($indexes, $this->theDealsIndexes());
        self::assertSame('discovery', $this->held(DealDocumentMother::inDiscovery()->id)?->stage);
    }

    public function test_a_rebuild_told_to_discard_the_unfinished_one_deletes_it_and_completes(): void
    {
        $this->elasticsearch()->indices()->create(['index' => self::OLD_REBUILD]);

        $this->adapter()->rebuild(new InMemoryDealDocuments(DealDocumentMother::inDiscovery()), true);

        self::assertNotContains(self::OLD_REBUILD, $this->theDealsIndexes());
        self::assertCount(1, $this->theDealsIndexes());
        self::assertEquals(DealDocumentMother::inDiscovery(), $this->held(DealDocumentMother::inDiscovery()->id));
    }

    public function test_a_rebuild_that_a_refused_document_stops_leaves_the_alias_where_it_was_and_no_new_index(): void
    {
        $this->adapter()->put(DealDocumentMother::inDiscovery());
        $targets = $this->aliasTargets();
        $broken = new DealDocument('0193a1b2-0000-7000-8000-0000000000d3', DealDocumentMother::inDiscovery()->customerId, DealDocumentMother::inDiscovery()->leadId, 'T', 1, 'EUR', 'discovery', DealDocumentMother::inDiscovery()->ownerId, null, 'not a date', 'x', null, 1);

        try {
            $this->adapter()->rebuild(new InMemoryDealDocuments($broken), false);
            self::fail('The rebuild should have been refused.');
        } catch (DealDocumentRefused) {
        }

        self::assertSame($targets, $this->aliasTargets());
        self::assertSame($targets, $this->theDealsIndexes());
        self::assertSame('discovery', $this->held(DealDocumentMother::inDiscovery()->id)?->stage);
    }

    private function adapter(): ElasticsearchDealSearchIndex
    {
        $adapter = $this->service('tests.elasticsearch_deal_search_index');
        self::assertInstanceOf(ElasticsearchDealSearchIndex::class, $adapter);

        return $adapter;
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

    /**
     * @param array<mixed> $source
     */
    private static function textOf(array $source, string $key): string
    {
        $value = $source[$key] ?? null;
        self::assertIsString($value);

        return $value;
    }

    /**
     * @param array<mixed> $source
     */
    private static function integerOf(array $source, string $key): int
    {
        $value = $source[$key] ?? null;
        self::assertIsInt($value);

        return $value;
    }

    private static function scalarText(mixed $value): string
    {
        self::assertTrue(\is_string($value) || \is_int($value));

        return (string) $value;
    }
}
