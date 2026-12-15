<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Application\EventHandler;

use App\Customers\Application\Command\RegisterCustomerFromLead;
use App\Customers\Application\Command\RegisterCustomerFromLeadHandler;
use App\Customers\Application\EventHandler\RegisterCustomerOnLeadConverted;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerStatus;
use App\Customers\Domain\Event\CustomerRegistered;
use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Shared\Application\CommandBus;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\Customers\InMemoryCustomerRepository;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RecordingCommandBus;
use Override;
use PHPUnit\Framework\TestCase;

final class RegisterCustomerOnLeadConvertedTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    public function test_the_conversion_dispatches_exactly_one_registration_of_the_customer(): void
    {
        $commands = new RecordingCommandBus();

        new RegisterCustomerOnLeadConverted($commands)(self::conversion('Example Ltd'));

        self::assertEquals(
            [new RegisterCustomerFromLead(
                customerId: CustomerMother::ID,
                leadId: CustomerMother::LEAD_ID,
                firstName: 'Ada',
                lastName: 'Nowak',
                email: CustomerMother::EMAIL,
                companyName: 'Example Ltd',
            )],
            $commands->dispatched,
        );
    }

    public function test_a_lead_without_a_company_registers_a_customer_without_one(): void
    {
        $commands = new RecordingCommandBus();

        new RegisterCustomerOnLeadConverted($commands)(self::conversion(null));

        self::assertCount(1, $commands->dispatched);
        self::assertInstanceOf(RegisterCustomerFromLead::class, $commands->dispatched[0]);
        self::assertNull($commands->dispatched[0]->companyName);
    }

    public function test_the_same_conversion_handled_twice_registers_one_customer(): void
    {
        $customers = new InMemoryCustomerRepository();
        $handler = new RegisterCustomerOnLeadConverted(self::busRegisteringInto($customers));

        $handler(self::conversion('Example Ltd'));
        $handler(self::conversion('Example Ltd'));

        self::assertCount(1, $customers->all());
        $events = $customers->get(CustomerId::fromString(CustomerMother::ID))->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CustomerRegistered::class, $events[0]);
    }

    public function test_a_conversion_handled_again_after_archiving_leaves_the_customer_archived(): void
    {
        $customers = new InMemoryCustomerRepository(CustomerMother::archived());

        new RegisterCustomerOnLeadConverted(self::busRegisteringInto($customers))(self::conversion('Example Ltd'));

        self::assertEquals([CustomerMother::archived()], $customers->all());
        self::assertSame(CustomerStatus::Archived, $customers->get(CustomerId::fromString(CustomerMother::ID))->status);
    }

    private static function busRegisteringInto(InMemoryCustomerRepository $customers): CommandBus
    {
        $register = new RegisterCustomerFromLeadHandler($customers, new FixedClock(self::NOW));

        return new readonly class($register) implements CommandBus {
            public function __construct(private RegisterCustomerFromLeadHandler $register)
            {
            }

            #[Override]
            public function dispatch(object $command): void
            {
                \assert($command instanceof RegisterCustomerFromLead);
                ($this->register)($command);
            }
        };
    }

    private static function conversion(?string $companyName): LeadConvertedV1
    {
        return new LeadConvertedV1(
            leadId: CustomerMother::LEAD_ID,
            customerId: CustomerMother::ID,
            dealId: '0193a1b2-0000-7000-8000-0000000000d1',
            firstName: 'Ada',
            lastName: 'Nowak',
            email: CustomerMother::EMAIL,
            companyName: $companyName,
            ownerId: '0193a1b2-0000-7000-8000-0000000000a1',
            estimatedValueAmount: 150000,
            estimatedValueCurrency: 'EUR',
            occurredAt: '2026-11-14T14:00:00Z',
        );
    }
}
