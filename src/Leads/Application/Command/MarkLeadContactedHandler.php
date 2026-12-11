<?php declare(strict_types=1);

namespace App\Leads\Application\Command;

use App\Leads\Contracts\Command\MarkLeadContacted;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

final readonly class MarkLeadContactedHandler implements CommandHandler
{
    public function __construct(
        private LeadRepository $leads,
        private Clock $clock,
    ) {
    }

    public function __invoke(MarkLeadContacted $command): void
    {
        $lead = $this->leads->get(LeadId::fromString($command->leadId));
        $lead->markContacted($this->clock);

        $this->leads->save($lead);
    }
}
