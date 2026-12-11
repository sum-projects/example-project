<?php declare(strict_types=1);

namespace App\Leads\Application\Command;

use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;
use App\Shared\Domain\SalesRepId;

final readonly class AssignLeadOwnerHandler implements CommandHandler
{
    public function __construct(
        private LeadRepository $leads,
        private Clock $clock,
    ) {
    }

    public function __invoke(AssignLeadOwner $command): void
    {
        $lead = $this->leads->get(LeadId::fromString($command->leadId));
        $lead->assignOwner(SalesRepId::fromString($command->ownerId), $this->clock);

        $this->leads->save($lead);
    }
}
