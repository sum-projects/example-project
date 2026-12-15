<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Application\Query\DealReadModel;
use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use Override;

final readonly class InMemoryDealReadModel implements DealReadModel
{
    /** @var list<DealView> */
    private array $views;

    public function __construct(DealView ...$views)
    {
        $this->views = array_values($views);
    }

    #[Override]
    public function find(string $dealId): ?DealView
    {
        return array_find($this->views, static fn (DealView $view): bool => $view->id === $dealId);
    }

    #[Override]
    public function list(ListDeals $query): DealList
    {
        $matching = array_values(array_filter(
            $this->views,
            static fn (DealView $view): bool => \in_array($query->stage, [null, $view->stage], true)
                && \in_array($query->customerId, [null, $view->customerId], true)
                && \in_array($query->ownerId, [null, $view->ownerId], true),
        ));

        return new DealList(
            \array_slice($matching, ($query->page - 1) * $query->perPage, $query->perPage),
            $query->page,
            $query->perPage,
            \count($matching),
        );
    }
}
