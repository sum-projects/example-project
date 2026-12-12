<?php declare(strict_types=1);

namespace App\Sales\Application\Command;

use App\Sales\Domain\CustomerId;
use App\Sales\Domain\Deal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealRepository;
use App\Sales\Domain\DealTitle;
use App\Sales\Domain\LeadId;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;

final readonly class OpenDealFromLeadHandler implements CommandHandler
{
    public function __construct(
        private DealRepository $deals,
        private Clock $clock,
    ) {
    }

    public function __invoke(OpenDealFromLead $command): void
    {
        $id = DealId::fromString($command->dealId);

        $conversionHandledBefore = $this->deals->exists($id);
        if ($conversionHandledBefore) {
            return;
        }

        $deal = Deal::openFromLead(
            $id,
            CustomerId::fromString($command->customerId),
            LeadId::fromString($command->leadId),
            DealTitle::initial($command->companyName, $command->firstName, $command->lastName),
            new Money($command->valueAmount, Currency::fromCode($command->valueCurrency)),
            SalesRepId::fromString($command->ownerId),
            $this->clock,
        );

        $this->deals->save($deal);
    }
}
