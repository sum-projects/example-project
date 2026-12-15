<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Application\Projection\DealDocuments;
use App\Sales\Application\Projection\DealSearchIndex;
use App\Shared\Domain\Clock;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexOutcome;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexSetup;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexState;
use Elastic\Elasticsearch\Client;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Throwable;

final readonly class ElasticsearchDealSearchIndex implements DealSearchIndex, SearchIndexSetup
{
    private const int CHUNK = 500;
    private const int VERSION_CONFLICT = 409;
    private const int NOT_FOUND = 404;
    private const string ALREADY_EXISTS = 'resource_already_exists_exception';

    public function __construct(
        private Client $client,
        #[Target('maintenanceClient')]
        private Client $maintenanceClient,
        private DealIndex $index,
        private Clock $clock,
        private DealDocuments $documents,
    ) {
    }

    #[Override]
    public function put(DealDocument $document): void
    {
        try {
            DealSearchCall::run(fn (): mixed => $this->client->index([
                'index' => $this->index->alias(),
                'id' => $document->id,
                'version' => $document->version,
                'version_type' => 'external',
                'require_alias' => true,
                'include_source_on_error' => false,
                'body' => DealIndex::source($document),
            ]));
        } catch (DealDocumentRefused $refused) {
            if (self::VERSION_CONFLICT !== $refused->status) {
                throw $refused;
            }
        }
    }

    #[Override]
    public function rebuild(DealDocuments $source, bool $discardUnfinished): int
    {
        $current = $this->aliasTargets();
        $unfinished = array_values(array_diff($this->indexesOfAlias(), $current));

        if ([] !== $unfinished) {
            if (!$discardUnfinished) {
                throw new DealIndexRebuildUnfinished($unfinished);
            }

            $this->delete($unfinished);
        }

        $target = $this->index->rebuiltName($this->clock->now());
        $this->create($target);

        try {
            $count = $this->fill($source, $target);
            DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->refresh(['index' => $target]));
            $this->assertCreatedWithTheCurrentMapping($target);
            $replaced = $this->moveAlias($target);
        } catch (Throwable $failure) {
            $this->deleteWhateverTheOutcome([$target]);

            throw $failure;
        }

        $this->writeThroughAlias($source);
        $this->delete($replaced);

        return $count;
    }

    #[Override]
    public function name(): string
    {
        return $this->index->alias();
    }

    #[Override]
    public function setUp(): SearchIndexOutcome
    {
        if ([] !== $this->aliasTargets()) {
            return new SearchIndexOutcome($this->stateOfAliasedIndex());
        }

        $initial = $this->index->initialName();

        try {
            $this->create($initial);
        } catch (DealDocumentRefused $refused) {
            if (self::ALREADY_EXISTS !== $refused->errorType) {
                throw $refused;
            }

            if ([] !== $this->aliasTargets()) {
                return new SearchIndexOutcome($this->stateOfAliasedIndex());
            }
        }

        try {
            $filled = $this->fill($this->documents, $initial);
            DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->refresh(['index' => $initial]));
            $this->assertCreatedWithTheCurrentMapping($initial);
            $this->addAlias($initial);
        } catch (Throwable $failure) {
            $this->deleteWhateverTheOutcome([$initial]);

            throw $failure;
        }

        return new SearchIndexOutcome(SearchIndexState::Created, $filled);
    }

    private function stateOfAliasedIndex(): SearchIndexState
    {
        return $this->liveMappingVersion($this->index->alias()) < DealIndex::MAPPING_VERSION ? SearchIndexState::Outdated : SearchIndexState::UpToDate;
    }

    /**
     * @param list<string> $names
     */
    private function deleteWhateverTheOutcome(array $names): void
    {
        try {
            $this->delete($names);
        } catch (Throwable) {
        }
    }

    private function create(string $name): void
    {
        DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->create(['index' => $name, 'body' => $this->index->definition()]));
    }

    /**
     * @param list<string> $names
     */
    private function delete(array $names): void
    {
        foreach ($names as $name) {
            DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->delete(['index' => $name, 'ignore_unavailable' => true]));
        }
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    private function aliasTargets(): array
    {
        try {
            $targets = DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->getAlias(['name' => $this->index->alias()]));
        } catch (DealDocumentRefused $refused) {
            if (self::NOT_FOUND !== $refused->status) {
                throw $refused;
            }

            return [];
        }

        return array_map(strval(...), array_keys($targets));
    }

    /**
     * @return list<string>
     */
    private function indexesOfAlias(): array
    {
        $indexes = DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->get(['index' => $this->index->namePattern()]));

        return array_map(strval(...), array_keys($indexes));
    }

    private function liveMappingVersion(string $index): int
    {
        $mappings = DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->getMapping(['index' => $index]));

        $versions = [];
        foreach ($mappings as $mapping) {
            $version = \is_array($mapping) && \is_array($mapping['mappings'] ?? null) && \is_array($mapping['mappings']['_meta'] ?? null)
                ? ($mapping['mappings']['_meta']['mapping_version'] ?? 0)
                : 0;
            $versions[] = \is_int($version) ? $version : 0;
        }

        return [] === $versions ? 0 : min($versions);
    }

    private function fill(DealDocuments $source, string $target): int
    {
        $count = 0;
        $chunk = [];

        foreach ($source->all() as $document) {
            $chunk[] = $document;

            if (self::CHUNK === \count($chunk)) {
                $count += $this->bulk($chunk, $target, false);
                $chunk = [];
            }
        }

        return $count + ([] === $chunk ? 0 : $this->bulk($chunk, $target, false));
    }

    private function writeThroughAlias(DealDocuments $source): int
    {
        $count = 0;
        $chunk = [];

        foreach ($source->all() as $document) {
            $chunk[] = $document;

            if (self::CHUNK === \count($chunk)) {
                $count += $this->bulk($chunk, $this->index->alias(), true);
                $chunk = [];
            }
        }

        return $count + ([] === $chunk ? 0 : $this->bulk($chunk, $this->index->alias(), true));
    }

    private function assertCreatedWithTheCurrentMapping(string $target): void
    {
        if (DealIndex::MAPPING_VERSION !== $this->liveMappingVersion($target)) {
            throw new DealIndexNotAsCreated($target);
        }
    }

    private function addAlias(string $index): void
    {
        DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->updateAliases(['body' => ['actions' => [
            ['add' => ['index' => $index, 'alias' => $this->index->alias(), 'is_write_index' => true]],
        ]]]));
    }

    /**
     * @param list<DealDocument> $documents
     */
    private function bulk(array $documents, string $target, bool $requireAlias): int
    {
        $body = [];
        foreach ($documents as $document) {
            $body[] = ['index' => ['_index' => $target, '_id' => $document->id, 'version' => $document->version, 'version_type' => 'external']];
            $body[] = DealIndex::source($document);
        }

        $result = DealSearchCall::run(fn (): mixed => $this->maintenanceClient->bulk([
            'require_alias' => $requireAlias,
            'include_source_on_error' => false,
            'body' => $body,
        ]));

        if (true === ($result['errors'] ?? false)) {
            $this->failOnRefusedItems($result['items'] ?? []);
        }

        return \count($documents);
    }

    private function failOnRefusedItems(mixed $items): void
    {
        foreach (\is_array($items) ? $items : [] as $item) {
            $outcome = \is_array($item) && \is_array($item['index'] ?? null) ? $item['index'] : [];
            $status = \is_int($outcome['status'] ?? null) ? $outcome['status'] : 0;

            if ($status < 400 || self::VERSION_CONFLICT === $status) {
                continue;
            }

            $type = \is_array($outcome['error'] ?? null) && \is_string($outcome['error']['type'] ?? null) ? $outcome['error']['type'] : 'unknown';

            throw new DealDocumentRefused($status, $type);
        }
    }

    /**
     * @return list<string>
     */
    private function moveAlias(string $target): array
    {
        $previous = array_values(array_diff($this->aliasTargets(), [$target]));
        $actions = array_map(fn (string $name): array => ['remove' => ['index' => $name, 'alias' => $this->index->alias()]], $previous);
        $actions[] = ['add' => ['index' => $target, 'alias' => $this->index->alias(), 'is_write_index' => true]];

        DealSearchCall::run(fn (): mixed => $this->maintenanceClient->indices()->updateAliases(['body' => ['actions' => $actions]]));

        return $previous;
    }
}
