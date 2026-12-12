<?php declare(strict_types=1);

namespace App\Tests\Integration\Customers\Infrastructure;

use App\Customers\Contracts\Query\CustomerView;
use App\Customers\Contracts\Query\ListCustomers;
use App\Customers\Domain\Customer;
use App\Customers\Infrastructure\Persistence\DoctrineCustomerRepository;
use App\Customers\Infrastructure\ReadModel\DbalCustomerReadModel;
use App\Tests\Support\Customers\CustomerBuilder;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class DbalCustomerReadModelTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    public function test_a_customer_is_mapped_field_by_field(): void
    {
        $this->store(CustomerBuilder::aCustomer()->withId(CustomerMother::ID)->build());

        self::assertEquals(new CustomerView(
            id: CustomerMother::ID,
            firstName: 'Ada',
            lastName: 'Nowak',
            email: 'ada@example.com',
            companyName: 'Example Ltd',
            status: 'active',
            leadId: CustomerMother::LEAD_ID,
            createdAt: '2026-11-14T14:00:01Z',
            updatedAt: '2026-11-14T14:00:01Z',
        ), $this->readModel()->find(CustomerMother::ID));
    }

    public function test_a_customer_without_a_company_has_a_null_company_name(): void
    {
        $this->store(CustomerBuilder::aCustomer()->withId(CustomerMother::ID)->withCompany(null)->build());

        self::assertNull($this->readModel()->find(CustomerMother::ID)?->companyName);
    }

    public function test_an_archived_customer_shows_the_moment_it_was_archived(): void
    {
        $this->store(CustomerBuilder::aCustomer()->withId(CustomerMother::ID)->archived()->build());

        $view = $this->readModel()->find(CustomerMother::ID);

        self::assertSame('archived', $view?->status);
        self::assertSame('2026-11-14T14:00:01Z', $view->createdAt);
        self::assertSame(CustomerMother::ARCHIVED_AT, $view->updatedAt);
    }

    public function test_a_customer_nobody_stored_is_not_found(): void
    {
        $this->store(CustomerBuilder::aCustomer()->build());

        self::assertNull($this->readModel()->find('0193a1b2-0000-7000-8000-0000000000ff'));
    }

    public function test_the_times_are_in_utc_whatever_the_zone_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $this->store(CustomerBuilder::aCustomer()->withId(CustomerMother::ID)->registeredAt('2026-11-14T23:30:00+00:00')->build());
        $this->connection()->executeStatement("SET TIME ZONE 'America/Los_Angeles'");

        self::assertSame('2026-11-14T23:30:00Z', $this->readModel()->find(CustomerMother::ID)?->createdAt);
        self::assertSame('2026-11-14T23:30:00Z', $this->readModel()->list(new ListCustomers())->items[0]->updatedAt);
    }

    public function test_an_empty_table_is_an_empty_list_with_a_total_of_zero(): void
    {
        $list = $this->readModel()->list(new ListCustomers());

        self::assertSame([], $list->items);
        self::assertSame(1, $list->page);
        self::assertSame(20, $list->perPage);
        self::assertSame(0, $list->total);
    }

    public function test_the_list_is_filtered_by_status(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['archived'], $this->emails(new ListCustomers(status: 'archived')));
        self::assertSame(['newest', 'oldest'], $this->emails(new ListCustomers(status: 'active')));
    }

    public function test_without_a_filter_the_list_has_customers_of_every_status(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['newest', 'archived', 'oldest'], $this->emails(new ListCustomers()));
    }

    public function test_the_total_counts_the_customers_that_match_and_not_those_of_the_page(): void
    {
        $this->storeOneOfEach();

        $list = $this->readModel()->list(new ListCustomers(status: 'active', perPage: 1));

        self::assertCount(1, $list->items);
        self::assertSame(2, $list->total);
    }

    public function test_the_list_runs_from_the_newest_customer_to_the_oldest(): void
    {
        $this->store(CustomerBuilder::aCustomer()->withId('0193a1b2-0000-7000-8000-0000000000c1')->withEmail('oldest@example.com')->registeredAt('2026-11-14T10:00:00Z')->build());
        $this->store(CustomerBuilder::aCustomer()->withId('0193a1b2-0000-7000-8000-0000000000c2')->withEmail('newest@example.com')->registeredAt('2026-11-14T12:00:00Z')->build());
        $this->store(CustomerBuilder::aCustomer()->withId('0193a1b2-0000-7000-8000-0000000000c3')->withEmail('middle@example.com')->registeredAt('2026-11-14T11:00:00Z')->build());

        self::assertSame(['newest', 'middle', 'oldest'], $this->emails(new ListCustomers()));
    }

    public function test_the_order_does_not_change_between_pages_of_customers_of_one_second(): void
    {
        foreach (range(1, 5) as $n) {
            $this->store(CustomerBuilder::aCustomer()->withId(\sprintf('0193a1b2-0000-7000-8000-00000000000%d', $n))->withEmail($n.'@example.com')->build());
        }

        $seen = [
            ...$this->emails(new ListCustomers(page: 1, perPage: 2)),
            ...$this->emails(new ListCustomers(page: 2, perPage: 2)),
            ...$this->emails(new ListCustomers(page: 3, perPage: 2)),
        ];

        self::assertSame(['5', '4', '3', '2', '1'], $seen);
    }

    public function test_a_page_carries_its_number_its_size_and_the_total(): void
    {
        foreach (range(1, 5) as $n) {
            $this->store(CustomerBuilder::aCustomer()->withId(\sprintf('0193a1b2-0000-7000-8000-00000000000%d', $n))->withEmail($n.'@example.com')->registeredAt('2026-11-14T1'.$n.':00:00Z')->build());
        }

        $list = $this->readModel()->list(new ListCustomers(page: 2, perPage: 2));

        self::assertSame(['3', '2'], array_map(static fn (CustomerView $view): string => explode('@', $view->email)[0], $list->items));
        self::assertSame(2, $list->page);
        self::assertSame(2, $list->perPage);
        self::assertSame(5, $list->total);
    }

    public function test_a_page_past_the_end_is_empty_and_still_has_the_total(): void
    {
        foreach (range(1, 3) as $n) {
            $this->store(CustomerBuilder::aCustomer()->withId(\sprintf('0193a1b2-0000-7000-8000-00000000000%d', $n))->build());
        }

        $list = $this->readModel()->list(new ListCustomers(page: 9));

        self::assertSame([], $list->items);
        self::assertSame(9, $list->page);
        self::assertSame(3, $list->total);
    }

    public function test_a_filter_that_matches_nothing_is_an_empty_list(): void
    {
        $this->store(CustomerBuilder::aCustomer()->build());

        $list = $this->readModel()->list(new ListCustomers(status: 'archived'));

        self::assertSame([], $list->items);
        self::assertSame(0, $list->total);
    }

    private function storeOneOfEach(): void
    {
        $this->store(CustomerBuilder::aCustomer()->withId('0193a1b2-0000-7000-8000-0000000000c1')->withEmail('oldest@example.com')->registeredAt('2026-11-14T10:00:00Z')->build());
        $this->store(CustomerBuilder::aCustomer()->withId('0193a1b2-0000-7000-8000-0000000000c2')->withEmail('archived@example.com')->registeredAt('2026-11-14T11:00:00Z')->archived()->build());
        $this->store(CustomerBuilder::aCustomer()->withId('0193a1b2-0000-7000-8000-0000000000c3')->withEmail('newest@example.com')->registeredAt('2026-11-14T12:00:00Z')->build());
    }

    /**
     * @return list<string>
     */
    private function emails(ListCustomers $query): array
    {
        return array_map(static fn (CustomerView $view): string => explode('@', $view->email)[0], $this->readModel()->list($query)->items);
    }

    private function store(Customer $customer): void
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        new DoctrineCustomerRepository($manager, $this->connection())->save($customer);
        $manager->flush();
        $manager->clear();
    }

    private function readModel(): DbalCustomerReadModel
    {
        return new DbalCustomerReadModel($this->connection());
    }
}
