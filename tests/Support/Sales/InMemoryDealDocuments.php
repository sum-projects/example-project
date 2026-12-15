<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Application\Projection\DealDocuments;
use Override;

final class InMemoryDealDocuments implements DealDocuments
{
    /** @var array<string, DealDocument> */
    private array $documents = [];

    public function __construct(DealDocument ...$documents)
    {
        array_walk($documents, $this->hold(...));
    }

    public function hold(DealDocument $currentState): void
    {
        $this->documents[$currentState->id] = $currentState;
    }

    #[Override]
    public function find(string $dealId): ?DealDocument
    {
        return $this->documents[$dealId] ?? null;
    }

    #[Override]
    public function all(): iterable
    {
        yield from array_values($this->documents);
    }
}
