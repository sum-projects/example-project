<?php declare(strict_types=1);

namespace App\Sales\Application\Query;

use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\ListDeals;
use App\Shared\Application\QueryHandler;

final readonly class ListDealsHandler implements QueryHandler
{
    public function __construct(private DealReadModel $deals)
    {
    }

    public function __invoke(ListDeals $query): DealList
    {
        return $this->deals->list($query);
    }
}
