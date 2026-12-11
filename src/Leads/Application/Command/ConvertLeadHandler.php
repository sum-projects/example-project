<?php declare(strict_types=1);

namespace App\Leads\Application\Command;

use App\Leads\Contracts\Command\ConvertLead;
use App\Leads\Domain\CustomerId;
use App\Leads\Domain\DealId;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

final readonly class ConvertLeadHandler implements CommandHandler
{
    public function __construct(
        private LeadRepository $leads,
        private Clock $clock,
    ) {
    }

    public function __invoke(ConvertLead $command): void
    {
        $lead = $this->leads->get(LeadId::fromString($command->leadId));
        $lead->convert(
            CustomerId::fromString($command->customerId),
            DealId::fromString($command->dealId),
            $this->clock,
        );

        $this->leads->save($lead);
    }
}
