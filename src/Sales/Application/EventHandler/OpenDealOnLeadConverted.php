<?php declare(strict_types=1);

namespace App\Sales\Application\EventHandler;

use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Sales\Application\Command\OpenDealFromLead;
use App\Shared\Application\CommandBus;
use App\Shared\Application\EventHandler;

final readonly class OpenDealOnLeadConverted implements EventHandler
{
    public function __construct(private CommandBus $commands)
    {
    }

    public function __invoke(LeadConvertedV1 $event): void
    {
        $this->commands->dispatch(new OpenDealFromLead(
            dealId: $event->dealId,
            customerId: $event->customerId,
            leadId: $event->leadId,
            companyName: $event->companyName,
            firstName: $event->firstName,
            lastName: $event->lastName,
            ownerId: $event->ownerId,
            valueAmount: $event->estimatedValueAmount,
            valueCurrency: $event->estimatedValueCurrency,
        ));
    }
}
