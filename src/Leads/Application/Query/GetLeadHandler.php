<?php declare(strict_types=1);

namespace App\Leads\Application\Query;

use App\Leads\Contracts\Query\GetLead;
use App\Leads\Contracts\Query\LeadView;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadId;
use App\Shared\Application\QueryHandler;

final readonly class GetLeadHandler implements QueryHandler
{
    public function __construct(private LeadReadModel $leads)
    {
    }

    public function __invoke(GetLead $query): LeadView
    {
        $id = LeadId::fromString($query->leadId);

        return $this->leads->find($id->value) ?? throw LeadNotFound::withId($id);
    }
}
