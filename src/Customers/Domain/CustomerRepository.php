<?php declare(strict_types=1);

namespace App\Customers\Domain;

use App\Customers\Domain\Failure\CustomerNotFound;

interface CustomerRepository
{
    /**
     * @throws CustomerNotFound
     */
    public function get(CustomerId $id): Customer;

    public function save(Customer $customer): void;

    public function exists(CustomerId $id): bool;
}
