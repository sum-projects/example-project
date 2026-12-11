<?php declare(strict_types=1);

namespace App\Leads\Application\Command;

use App\Leads\Contracts\Command\QualifyLead;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;

final readonly class QualifyLeadHandler implements CommandHandler
{
    public function __construct(
        private LeadRepository $leads,
        private Clock $clock,
    ) {
    }

    public function __invoke(QualifyLead $command): void
    {
        $lead = $this->leads->get(LeadId::fromString($command->leadId));
        $lead->qualify(
            new Money($command->estimatedValueAmount, Currency::fromCode($command->estimatedValueCurrency)),
            $this->clock,
        );

        $this->leads->save($lead);
    }
}
