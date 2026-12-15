<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Application\Projection\DealDocuments;
use App\Sales\Application\Projection\DealSearchIndex;
use Override;

final class InMemoryDealSearchIndex implements DealSearchIndex
{
    /** @var array<string, DealDocument> */
    private array $documents = [];

    public function __construct(DealDocument ...$documents)
    {
        array_walk($documents, $this->put(...));
    }

    #[Override]
    public function put(DealDocument $document): void
    {
        $held = $this->documents[$document->id] ?? null;

        if (null !== $held && $held->version >= $document->version) {
            return;
        }

        $this->documents[$document->id] = $document;
    }

    #[Override]
    public function rebuild(DealDocuments $source, bool $discardUnfinished): int
    {
        $rebuilt = new self();
        foreach ($source->all() as $document) {
            $rebuilt->put($document);
        }

        $this->documents = $rebuilt->documents;

        return \count($this->documents);
    }

    public function find(string $dealId): ?DealDocument
    {
        return $this->documents[$dealId] ?? null;
    }

    /**
     * @return list<DealDocument>
     */
    public function all(): array
    {
        return array_values($this->documents);
    }
}
