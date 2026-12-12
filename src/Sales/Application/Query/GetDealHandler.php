<?php declare(strict_types=1);

namespace App\Sales\Application\Query;

use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\GetDeal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\Failure\DealNotFound;
use App\Shared\Application\QueryHandler;

final readonly class GetDealHandler implements QueryHandler
{
    public function __construct(private DealReadModel $deals)
    {
    }

    public function __invoke(GetDeal $query): DealView
    {
        $id = DealId::fromString($query->dealId);

        return $this->deals->find($id->value) ?? throw DealNotFound::withId($id);
    }
}
