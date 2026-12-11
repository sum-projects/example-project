<?php declare(strict_types=1);

namespace App\Leads\Application\Query;

use App\Leads\Contracts\Query\LeadList;
use App\Leads\Contracts\Query\LeadView;
use App\Leads\Contracts\Query\ListLeads;

interface LeadReadModel
{
    public function find(string $leadId): ?LeadView;

    public function list(ListLeads $query): LeadList;
}
