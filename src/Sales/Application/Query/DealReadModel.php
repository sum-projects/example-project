<?php declare(strict_types=1);

namespace App\Sales\Application\Query;

use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;

interface DealReadModel
{
    public function find(string $dealId): ?DealView;

    public function list(ListDeals $query): DealList;
}
