<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Domain\Deal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealRepository;
use App\Sales\Domain\Failure\DealNotFound;
use Override;

final class InMemoryDealRepository implements DealRepository
{
    /** @var array<string, Deal> */
    private array $deals = [];

    public function __construct(Deal ...$deals)
    {
        array_walk($deals, $this->save(...));
    }

    #[Override]
    public function get(DealId $id): Deal
    {
        return clone ($this->deals[$id->value] ?? throw DealNotFound::withId($id));
    }

    #[Override]
    public function save(Deal $deal): void
    {
        $this->deals[$deal->id->value] = clone $deal;
    }

    #[Override]
    public function exists(DealId $id): bool
    {
        return isset($this->deals[$id->value]);
    }

    /**
     * @return list<Deal>
     */
    public function all(): array
    {
        return array_values(array_map(static fn (Deal $deal): Deal => clone $deal, $this->deals));
    }
}
