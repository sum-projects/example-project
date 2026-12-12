<?php declare(strict_types=1);

namespace App\Tests\Integration\Customers\Infrastructure;

use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerRepository;
use App\Customers\Domain\CustomerStatus;
use App\Customers\Domain\Failure\CustomerNotFound;
use App\Tests\Support\Customers\CustomerBuilder;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\DataProvider;

trait CustomerRepositoryContract
{
    private const string UNKNOWN_ID = '0193a1b2-0000-7000-8000-0000000000ff';

    abstract protected function repository(): CustomerRepository;

    abstract protected function store(Customer $customer): void;

    /**
     * @return iterable<string, array{CustomerStatus}>
     */
    public static function provideStatuses(): iterable
    {
        foreach (CustomerStatus::cases() as $status) {
            yield $status->value => [$status];
        }
    }

    #[DataProvider('provideStatuses')]
    public function test_a_customer_in_every_status_comes_back_as_it_was_stored(CustomerStatus $status): void
    {
        $customer = CustomerMother::inStatus($status);
        $this->store($customer);

        self::assertSameCustomer($customer, $this->repository()->get($customer->id));
    }

    public function test_a_customer_with_a_company_comes_back_whole(): void
    {
        $customer = CustomerBuilder::aCustomer()->withCompany('Example Ltd')->build();
        $this->store($customer);

        $found = $this->repository()->get($customer->id);

        self::assertSame('Example Ltd', $found->companyName?->value);
        self::assertSame(CustomerMother::LEAD_ID, $found->leadId->value);
    }

    public function test_a_customer_without_a_company_comes_back_with_null(): void
    {
        $customer = CustomerBuilder::aCustomer()->withCompany(null)->build();
        $this->store($customer);

        self::assertNull($this->repository()->get($customer->id)->companyName);
    }

    public function test_the_value_objects_come_back_normalised_and_with_their_own_types(): void
    {
        $customer = CustomerBuilder::aCustomer()->withName(' Zoë ', 'Łukasiewicz-Nowak')->withEmail('Ada.Nowak@Example.COM')->build();
        $this->store($customer);

        $found = $this->repository()->get($customer->id);

        self::assertSame('Zoë', $found->name->firstName);
        self::assertSame('Łukasiewicz-Nowak', $found->name->lastName);
        self::assertSame('ada.nowak@example.com', $found->email->value);
    }

    public function test_a_customer_that_was_stored_again_after_archiving_is_archived(): void
    {
        $customer = CustomerBuilder::aCustomer()->build();
        $this->store($customer);
        $loaded = $this->repository()->get($customer->id);
        $loaded->archive(new FixedClock(CustomerMother::ARCHIVED_AT));
        $this->store($loaded);

        $found = $this->repository()->get($customer->id);

        self::assertSame(CustomerStatus::Archived, $found->status);
        self::assertSame(CustomerMother::ARCHIVED_AT, $found->updatedAt->format('Y-m-d\TH:i:s\Z'));
    }

    public function test_a_stored_customer_exists(): void
    {
        $customer = CustomerBuilder::aCustomer()->build();
        $this->store($customer);

        self::assertTrue($this->repository()->exists($customer->id));
    }

    public function test_a_customer_nobody_stored_does_not_exist(): void
    {
        $this->store(CustomerBuilder::aCustomer()->build());

        self::assertFalse($this->repository()->exists(CustomerId::fromString(self::UNKNOWN_ID)));
    }

    public function test_a_customer_nobody_stored_is_not_found(): void
    {
        try {
            $this->repository()->get(CustomerId::fromString(self::UNKNOWN_ID));
            self::fail('A customer nobody stored should not be found.');
        } catch (CustomerNotFound $failure) {
            self::assertSame('customer-not-found', $failure->failureCode);
        }
    }

    public function test_a_customer_is_found_by_its_identifier_and_no_other(): void
    {
        $this->store(CustomerBuilder::aCustomer()->withId('0193a1b2-0000-7000-8000-0000000000c1')->withEmail('one@example.com')->build());
        $this->store(CustomerBuilder::aCustomer()->withId('0193a1b2-0000-7000-8000-0000000000c2')->withEmail('two@example.com')->build());

        self::assertSame('two@example.com', $this->repository()->get(CustomerId::fromString('0193a1b2-0000-7000-8000-0000000000c2'))->email->value);
    }

    protected static function assertSameCustomer(Customer $expected, Customer $actual): void
    {
        self::assertTrue($expected->id->equals($actual->id));
        self::assertTrue($expected->leadId->equals($actual->leadId));
        self::assertEquals($expected->name, $actual->name);
        self::assertTrue($expected->email->equals($actual->email));
        self::assertEquals($expected->companyName, $actual->companyName);
        self::assertSame($expected->status, $actual->status);
        self::assertSame($expected->createdAt->getTimestamp(), $actual->createdAt->getTimestamp());
        self::assertSame($expected->updatedAt->getTimestamp(), $actual->updatedAt->getTimestamp());
    }
}
