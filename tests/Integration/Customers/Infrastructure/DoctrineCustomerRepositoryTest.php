<?php declare(strict_types=1);

namespace App\Tests\Integration\Customers\Infrastructure;

use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerRepository;
use App\Customers\Infrastructure\Persistence\DoctrineCustomerRepository;
use App\Tests\Support\Customers\CustomerBuilder;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;

final class DoctrineCustomerRepositoryTest extends SharedKernelTestCase
{
    use CustomerRepositoryContract;
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    protected function repository(): CustomerRepository
    {
        return new DoctrineCustomerRepository($this->entities(), $this->connection());
    }

    protected function store(Customer $customer): void
    {
        $this->repository()->save($customer);
        $this->entities()->flush();
        $this->entities()->clear();
    }

    public function test_saving_a_customer_does_not_write_it_until_the_pipeline_flushes(): void
    {
        $this->repository()->save(CustomerBuilder::aCustomer()->build());

        self::assertSame(0, $this->rows());

        $this->entities()->flush();

        self::assertSame(1, $this->rows());
    }

    public function test_the_version_of_a_customer_advances_with_each_write(): void
    {
        $customer = CustomerBuilder::aCustomer()->build();
        self::assertSame(1, $customer->version);

        $this->repository()->save($customer);
        $this->entities()->flush();
        self::assertSame(1, Sql::int($this->connection(), 'SELECT version FROM customers.customer'));

        $customer->archive(new FixedClock(CustomerMother::ARCHIVED_AT));
        $this->entities()->flush();
        self::assertSame(2, $customer->version);
        self::assertSame(2, Sql::int($this->connection(), 'SELECT version FROM customers.customer'));
    }

    public function test_a_flush_that_changes_nothing_leaves_the_version_alone(): void
    {
        $customer = CustomerBuilder::aCustomer()->build();
        $this->store($customer);
        $loaded = $this->repository()->get($customer->id);

        $this->entities()->flush();

        self::assertSame(1, Sql::int($this->connection(), 'SELECT version FROM customers.customer'));
        self::assertSame(1, $loaded->version);
    }

    public function test_a_write_of_a_customer_that_another_request_changed_is_refused_and_leaves_the_other_change(): void
    {
        $customer = CustomerBuilder::aCustomer()->build();
        $this->store($customer);
        $loaded = $this->repository()->get($customer->id);
        $this->connection()->executeStatement('UPDATE customers.customer SET version = version + 1');
        $loaded->archive(new FixedClock(CustomerMother::ARCHIVED_AT));

        try {
            $this->entities()->flush();
            self::fail('The write should have lost the race.');
        } catch (OptimisticLockException) {
        }

        self::assertSame('active', Sql::string($this->connection(), 'SELECT status FROM customers.customer'));
        self::assertSame(2, Sql::int($this->connection(), 'SELECT version FROM customers.customer'));
    }

    public function test_the_timestamps_are_kept_to_the_second_and_as_the_same_instant(): void
    {
        $customer = CustomerBuilder::aCustomer()->registeredAt('2026-11-14T10:00:00.987654+00:00')->build();
        $this->store($customer);

        $found = $this->repository()->get($customer->id);

        self::assertSame(1794650400, $found->createdAt->getTimestamp());
        self::assertSame('000000', $found->createdAt->format('u'), 'The fraction of a second is not kept.');
        self::assertSame(1794650400, $found->updatedAt->getTimestamp());
    }

    public function test_the_timestamps_are_stored_in_utc_whatever_the_zone_of_the_clock_and_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $this->store(CustomerBuilder::aCustomer()->registeredAt('2026-11-14T10:00:00+02:00')->build());

        self::assertSame('2026-11-14 08:00:00', $this->connection()->fetchOne("SELECT to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') FROM customers.customer"));
    }

    private function rows(): int
    {
        return Sql::int($this->connection(), 'SELECT COUNT(*) FROM customers.customer');
    }

    private function entities(): EntityManagerInterface
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }
}
