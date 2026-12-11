<?php declare(strict_types=1);

namespace App\Leads\Application\Command;

use App\Leads\Contracts\Command\DisqualifyLead;
use App\Leads\Domain\DisqualificationReason;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

final readonly class DisqualifyLeadHandler implements CommandHandler
{
    public function __construct(
        private LeadRepository $leads,
        private Clock $clock,
    ) {
    }

    public function __invoke(DisqualifyLead $command): void
    {
        $lead = $this->leads->get(LeadId::fromString($command->leadId));
        $lead->disqualify(new DisqualificationReason($command->reason), $this->clock);

        $this->leads->save($lead);
    }
}
