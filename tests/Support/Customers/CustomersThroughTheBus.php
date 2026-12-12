<?php declare(strict_types=1);

namespace App\Tests\Support\Customers;

use App\Customers\Contracts\Query\CustomerView;
use App\Customers\Contracts\Query\GetCustomer;
use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Shared\Application\QueryBus;
use App\Tests\Support\Leads\LeadConvertedMother;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

trait CustomersThroughTheBus
{
    abstract protected function queries(): QueryBus;

    abstract protected function connection(): Connection;

    abstract protected function uuid(): string;

    abstract protected function service(string $id): object;

    protected function receiveFromTheCustomersQueue(LeadConvertedV1 $event): void
    {
        $bus = $this->service('tests.event_bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new Envelope($event, [new ReceivedStamp('customers')]));
    }

    protected function registered(?string $customerId = null, ?string $email = null, ?string $companyName = 'Example Ltd', ?string $leadId = null): string
    {
        $customerId ??= $this->uuid();
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event(
            customerId: $customerId,
            leadId: $leadId ?? $this->uuid(),
            email: $email ?? \sprintf('%s@example.com', substr($customerId, -6)),
            companyName: $companyName,
        ));

        return $customerId;
    }

    protected function customer(string $id): CustomerView
    {
        return $this->queries()->ask(new GetCustomer($id), CustomerView::class);
    }

    protected function customerCount(): int
    {
        return Sql::int($this->connection(), 'SELECT COUNT(*) FROM customers.customer');
    }
}
