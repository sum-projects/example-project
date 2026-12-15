<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Application\Command;

use App\Customers\Application\Command\ArchiveCustomerHandler;
use App\Customers\Contracts\Command\ArchiveCustomer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerStatus;
use App\Customers\Domain\Event\CustomerArchived;
use App\Customers\Domain\Failure\CustomerAlreadyArchived;
use App\Customers\Domain\Failure\CustomerNotFound;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\Customers\InMemoryCustomerRepository;
use App\Tests\Support\FixedClock;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ArchiveCustomerHandlerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string OTHER_ID = '0193a1b2-0000-7000-8000-0000000000c2';

    public function test_the_customer_is_archived_and_saved(): void
    {
        $customers = new InMemoryCustomerRepository(CustomerMother::active(), CustomerMother::active(self::OTHER_ID));

        self::handle($customers, new ArchiveCustomer(CustomerMother::ID));

        $customer = $customers->get(CustomerId::fromString(CustomerMother::ID));
        self::assertSame(CustomerStatus::Archived, $customer->status);
        self::assertEquals(new DateTimeImmutable(self::NOW), $customer->updatedAt);
        self::assertEquals([new CustomerArchived($customer->id, new DateTimeImmutable(self::NOW))], $customer->releaseEvents());
        self::assertEquals(CustomerMother::active(self::OTHER_ID), $customers->get(CustomerId::fromString(self::OTHER_ID)));
    }

    public function test_an_identifier_is_read_in_upper_case_too(): void
    {
        $customers = new InMemoryCustomerRepository(CustomerMother::active());

        self::handle($customers, new ArchiveCustomer(strtoupper(CustomerMother::ID)));

        self::assertSame(CustomerStatus::Archived, $customers->get(CustomerId::fromString(CustomerMother::ID))->status);
    }

    public function test_an_archived_customer_is_refused_and_stays_as_it_was(): void
    {
        $archived = CustomerMother::archived();
        $customers = new InMemoryCustomerRepository($archived);

        try {
            self::handle($customers, new ArchiveCustomer(CustomerMother::ID));
        } catch (CustomerAlreadyArchived) {
            self::assertEquals([$archived], $customers->all());

            return;
        }

        self::fail('The customer was archived again.');
    }

    public function test_an_unknown_customer_is_not_found(): void
    {
        $this->expectException(CustomerNotFound::class);

        self::handle(new InMemoryCustomerRepository(), new ArchiveCustomer(CustomerMother::ID));
    }

    private static function handle(InMemoryCustomerRepository $customers, ArchiveCustomer $command): void
    {
        new ArchiveCustomerHandler($customers, new FixedClock(self::NOW))($command);
    }
}
