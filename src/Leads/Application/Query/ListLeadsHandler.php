<?php declare(strict_types=1);

namespace App\Leads\Application\Query;

use App\Leads\Contracts\Query\LeadList;
use App\Leads\Contracts\Query\ListLeads;
use App\Shared\Application\QueryHandler;

final readonly class ListLeadsHandler implements QueryHandler
{
    public function __construct(private LeadReadModel $leads)
    {
    }

    public function __invoke(ListLeads $query): LeadList
    {
        return $this->leads->list($query);
    }
}
