<?php declare(strict_types=1);

namespace App\Tests\Support\Customers;

use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerRepository;
use App\Customers\Domain\Failure\CustomerNotFound;
use Override;

final class InMemoryCustomerRepository implements CustomerRepository
{
    /** @var array<string, Customer> */
    private array $customers = [];

    public function __construct(Customer ...$customers)
    {
        array_walk($customers, $this->save(...));
    }

    #[Override]
    public function get(CustomerId $id): Customer
    {
        return clone ($this->customers[$id->value] ?? throw CustomerNotFound::withId($id));
    }

    #[Override]
    public function save(Customer $customer): void
    {
        $this->customers[$customer->id->value] = clone $customer;
    }

    #[Override]
    public function exists(CustomerId $id): bool
    {
        return isset($this->customers[$id->value]);
    }

    /**
     * @return list<Customer>
     */
    public function all(): array
    {
        return array_values(array_map(static fn (Customer $customer): Customer => clone $customer, $this->customers));
    }
}
