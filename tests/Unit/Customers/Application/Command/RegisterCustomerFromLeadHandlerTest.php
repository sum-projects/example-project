<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Application\Command;

use App\Customers\Application\Command\RegisterCustomerFromLead;
use App\Customers\Application\Command\RegisterCustomerFromLeadHandler;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerStatus;
use App\Customers\Domain\Event\CustomerRegistered;
use App\Customers\Domain\Failure\InvalidCompanyName;
use App\Customers\Domain\Failure\InvalidPersonName;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\InvalidEmail;
use App\Shared\Domain\Failure\InvalidIdentifier;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\Customers\InMemoryCustomerRepository;
use App\Tests\Support\FixedClock;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RegisterCustomerFromLeadHandlerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string LATER = '2026-11-16T09:30:00Z';

    private const string OTHER_ID = '0193a1b2-0000-7000-8000-0000000000c2';

    public function test_the_customer_is_registered_and_saved(): void
    {
        $customers = new InMemoryCustomerRepository(CustomerMother::active(self::OTHER_ID));

        self::handle($customers, self::registration(firstName: ' Ada', lastName: 'Nowak ', email: 'Ada@Example.com'));

        $customer = $customers->get(CustomerId::fromString(CustomerMother::ID));
        self::assertSame(CustomerMother::ID, $customer->id->value);
        self::assertSame(CustomerMother::LEAD_ID, $customer->leadId->value);
        self::assertSame('Ada', $customer->name->firstName);
        self::assertSame('Nowak', $customer->name->lastName);
        self::assertSame('ada@example.com', $customer->email->value);
        self::assertSame('Example Ltd', $customer->companyName?->value);
        self::assertSame(CustomerStatus::Active, $customer->status);
        self::assertEquals(new DateTimeImmutable(self::NOW), $customer->createdAt);
        $events = $customer->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CustomerRegistered::class, $events[0]);
        self::assertEquals(CustomerMother::active(self::OTHER_ID), $customers->get(CustomerId::fromString(self::OTHER_ID)));
    }

    public function test_the_company_is_optional(): void
    {
        $customers = new InMemoryCustomerRepository();

        self::handle($customers, self::registration(companyName: null));

        self::assertNull($customers->get(CustomerId::fromString(CustomerMother::ID))->companyName);
    }

    public function test_the_same_registration_twice_registers_one_customer_once(): void
    {
        $customers = new InMemoryCustomerRepository();

        self::handle($customers, self::registration());
        self::handle($customers, self::registration(), self::LATER);

        self::assertCount(1, $customers->all());
        $customer = $customers->get(CustomerId::fromString(CustomerMother::ID));
        self::assertEquals(new DateTimeImmutable(self::NOW), $customer->createdAt);
        self::assertCount(1, $customer->releaseEvents());
    }

    public function test_a_repeated_registration_leaves_an_archived_customer_archived(): void
    {
        $archived = CustomerMother::archived();
        $customers = new InMemoryCustomerRepository($archived);

        self::handle($customers, self::registration());

        self::assertEquals([$archived], $customers->all());
        self::assertSame(CustomerStatus::Archived, $customers->get(CustomerId::fromString(CustomerMother::ID))->status);
    }

    public function test_a_repeated_registration_never_changes_the_customer_it_found(): void
    {
        $customer = CustomerMother::active();
        $customers = new InMemoryCustomerRepository($customer);

        self::handle($customers, self::registration(firstName: 'Eva', lastName: 'Kowalska', email: 'eva@example.com', companyName: null));

        self::assertEquals([$customer], $customers->all());
    }

    /**
     * @return iterable<string, array{RegisterCustomerFromLead, class-string<Failure>}>
     */
    public static function refusedRegistrations(): iterable
    {
        yield 'a customer identifier that is not a UUID v7' => [self::registration(customerId: 'customer'), InvalidIdentifier::class];
        yield 'a lead identifier that is not a UUID v7' => [self::registration(leadId: 'lead'), InvalidIdentifier::class];
        yield 'an empty first name' => [self::registration(firstName: ' '), InvalidPersonName::class];
        yield 'an empty last name' => [self::registration(lastName: ''), InvalidPersonName::class];
        yield 'a malformed email' => [self::registration(email: 'ada@'), InvalidEmail::class];
        yield 'an empty company' => [self::registration(companyName: ''), InvalidCompanyName::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('refusedRegistrations')]
    public function test_a_value_the_rules_of_customers_refuse_saves_nothing(RegisterCustomerFromLead $command, string $type): void
    {
        $customers = new InMemoryCustomerRepository();

        try {
            self::handle($customers, $command);
        } catch (Failure $failure) {
            self::assertInstanceOf($type, $failure);
            self::assertSame([], $customers->all());

            return;
        }

        self::fail('The customer was registered.');
    }

    private static function registration(
        string $customerId = CustomerMother::ID,
        string $leadId = CustomerMother::LEAD_ID,
        string $firstName = 'Ada',
        string $lastName = 'Nowak',
        string $email = CustomerMother::EMAIL,
        ?string $companyName = 'Example Ltd',
    ): RegisterCustomerFromLead {
        return new RegisterCustomerFromLead($customerId, $leadId, $firstName, $lastName, $email, $companyName);
    }

    private static function handle(InMemoryCustomerRepository $customers, RegisterCustomerFromLead $command, string $now = self::NOW): void
    {
        new RegisterCustomerFromLeadHandler($customers, new FixedClock($now))($command);
    }
}
