<?php declare(strict_types=1);

namespace App\Customers\Application\EventHandler;

use App\Customers\Application\Command\RegisterCustomerFromLead;
use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Shared\Application\CommandBus;
use App\Shared\Application\EventHandler;

final readonly class RegisterCustomerOnLeadConverted implements EventHandler
{
    public function __construct(private CommandBus $commands)
    {
    }

    public function __invoke(LeadConvertedV1 $event): void
    {
        $this->commands->dispatch(new RegisterCustomerFromLead(
            customerId: $event->customerId,
            leadId: $event->leadId,
            firstName: $event->firstName,
            lastName: $event->lastName,
            email: $event->email,
            companyName: $event->companyName,
        ));
    }
}
