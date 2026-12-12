<?php declare(strict_types=1);

namespace App\Tests\Integration\Customers\Infrastructure;

use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerRepository;
use App\Tests\Support\Customers\InMemoryCustomerRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryCustomerRepositoryTest extends TestCase
{
    use CustomerRepositoryContract;

    private InMemoryCustomerRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryCustomerRepository();
    }

    protected function repository(): CustomerRepository
    {
        return $this->repository;
    }

    protected function store(Customer $customer): void
    {
        $this->repository->save($customer);
    }
}
