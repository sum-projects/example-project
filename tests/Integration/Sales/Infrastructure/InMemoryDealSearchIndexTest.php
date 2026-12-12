<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Application\Projection\DealSearchIndex;
use App\Tests\Support\Sales\InMemoryDealSearchIndex;
use PHPUnit\Framework\TestCase;

final class InMemoryDealSearchIndexTest extends TestCase
{
    use DealSearchIndexContract;

    private InMemoryDealSearchIndex $index;

    protected function setUp(): void
    {
        $this->index = new InMemoryDealSearchIndex();
    }

    protected function index(): DealSearchIndex
    {
        return $this->index;
    }

    protected function held(string $dealId): ?DealDocument
    {
        return $this->index->find($dealId);
    }
}
