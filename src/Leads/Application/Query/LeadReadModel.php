<?php declare(strict_types=1);

namespace App\Leads\Application\Query;

use App\Leads\Contracts\Query\LeadList;
use App\Leads\Contracts\Query\LeadView;
use App\Leads\Contracts\Query\ListLeads;

interface LeadReadModel
{
    public function find(string $leadId): ?LeadView;

    /**
     * The leads that match every given filter, from the newest to the oldest. A page past the
     * last one has no items and still carries the total.
     */
    public function list(ListLeads $query): LeadList;
}
