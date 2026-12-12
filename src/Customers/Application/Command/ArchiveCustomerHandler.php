<?php declare(strict_types=1);

namespace App\Customers\Application\Command;

use App\Customers\Contracts\Command\ArchiveCustomer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

final readonly class ArchiveCustomerHandler implements CommandHandler
{
    public function __construct(
        private CustomerRepository $customers,
        private Clock $clock,
    ) {
    }

    public function __invoke(ArchiveCustomer $command): void
    {
        $customer = $this->customers->get(CustomerId::fromString($command->customerId));
        $customer->archive($this->clock);

        $this->customers->save($customer);
    }
}
