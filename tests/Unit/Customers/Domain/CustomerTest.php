<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Domain;

use App\Customers\Domain\CompanyName;
use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerStatus;
use App\Customers\Domain\Event\CustomerArchived;
use App\Customers\Domain\Event\CustomerRegistered;
use App\Customers\Domain\Failure\CustomerAlreadyArchived;
use App\Customers\Domain\LeadId;
use App\Customers\Domain\PersonName;
use App\Shared\Domain\Email;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\FixedClock;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CustomerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    public function test_a_customer_registered_from_a_lead_is_active(): void
    {
        $id = CustomerId::fromString(CustomerMother::ID);
        $leadId = LeadId::fromString(CustomerMother::LEAD_ID);
        $name = new PersonName('Ada', 'Nowak');
        $email = new Email(CustomerMother::EMAIL);
        $companyName = new CompanyName('Example Ltd');

        $customer = Customer::registerFromLead($id, $leadId, $name, $email, $companyName, self::clock());

        self::assertSame($id, $customer->id);
        self::assertSame($leadId, $customer->leadId);
        self::assertSame($name, $customer->name);
        self::assertSame($email, $customer->email);
        self::assertSame($companyName, $customer->companyName);
        self::assertSame(CustomerStatus::Active, $customer->status);
        self::assertEquals(self::now(), $customer->createdAt);
        self::assertEquals(self::now(), $customer->updatedAt);
        self::assertSame(1, $customer->version);
        self::assertEquals(
            [new CustomerRegistered($id, $leadId, $name, $email, $companyName, self::now())],
            $customer->releaseEvents(),
        );
    }

    public function test_a_customer_can_be_registered_without_a_company(): void
    {
        $customer = Customer::registerFromLead(
            CustomerId::fromString(CustomerMother::ID),
            LeadId::fromString(CustomerMother::LEAD_ID),
            new PersonName('Ada', 'Nowak'),
            new Email(CustomerMother::EMAIL),
            null,
            self::clock(),
        );

        self::assertNull($customer->companyName);
        $events = $customer->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CustomerRegistered::class, $events[0]);
        self::assertNull($events[0]->companyName);
    }

    public function test_an_active_customer_can_be_archived(): void
    {
        $customer = CustomerMother::active();

        $customer->archive(self::clock());

        self::assertSame(CustomerStatus::Archived, $customer->status);
        self::assertEquals(self::now(), $customer->updatedAt);
        self::assertEquals(new DateTimeImmutable(CustomerMother::REGISTERED_AT), $customer->createdAt);
        self::assertEquals([new CustomerArchived($customer->id, self::now())], $customer->releaseEvents());
    }

    public function test_archiving_keeps_the_name_and_the_email(): void
    {
        $customer = CustomerMother::active();

        $customer->archive(self::clock());

        self::assertEquals(new PersonName('Ada', 'Nowak'), $customer->name);
        self::assertEquals(new Email(CustomerMother::EMAIL), $customer->email);
        self::assertEquals(new CompanyName('Example Ltd'), $customer->companyName);
        self::assertEquals(LeadId::fromString(CustomerMother::LEAD_ID), $customer->leadId);
    }

    public function test_an_archived_customer_cannot_be_archived_again(): void
    {
        $customer = CustomerMother::archived();
        $before = clone $customer;

        try {
            $customer->archive(self::clock());
        } catch (CustomerAlreadyArchived $failure) {
            self::assertSame('customer-already-archived', $failure->failureCode);
            self::assertSame('An archived customer cannot be archived again.', $failure->getMessage());
            self::assertEquals($before, $customer);
            self::assertEquals(new DateTimeImmutable(CustomerMother::ARCHIVED_AT), $customer->updatedAt);
            self::assertSame([], $customer->releaseEvents());

            return;
        }

        self::fail('The customer was archived again.');
    }

    private static function clock(): FixedClock
    {
        return new FixedClock(self::NOW);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW);
    }
}
