<?php declare(strict_types=1);

namespace App\Tests\Support\Customers;

use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerRepository;
use Override;

final class BlindableCustomerRepository implements CustomerRepository
{
    private bool $blind = false;

    public function __construct(private readonly CustomerRepository $inner)
    {
    }

    public function blind(): void
    {
        $this->blind = true;
    }

    #[Override]
    public function get(CustomerId $id): Customer
    {
        return $this->inner->get($id);
    }

    #[Override]
    public function save(Customer $customer): void
    {
        $this->inner->save($customer);
    }

    #[Override]
    public function exists(CustomerId $id): bool
    {
        return !$this->blind && $this->inner->exists($id);
    }
}
