<?php declare(strict_types=1);

namespace App\Customers\Application\Command;

use App\Customers\Domain\CompanyName;
use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerRepository;
use App\Customers\Domain\LeadId;
use App\Customers\Domain\PersonName;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Email;

final readonly class RegisterCustomerFromLeadHandler implements CommandHandler
{
    public function __construct(
        private CustomerRepository $customers,
        private Clock $clock,
    ) {
    }

    public function __invoke(RegisterCustomerFromLead $command): void
    {
        $id = CustomerId::fromString($command->customerId);

        $conversionHandledBefore = $this->customers->exists($id);
        if ($conversionHandledBefore) {
            return;
        }

        $customer = Customer::registerFromLead(
            $id,
            LeadId::fromString($command->leadId),
            new PersonName($command->firstName, $command->lastName),
            new Email($command->email),
            null === $command->companyName ? null : new CompanyName($command->companyName),
            $this->clock,
        );

        $this->customers->save($customer);
    }
}
