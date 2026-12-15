<?php declare(strict_types=1);

namespace App\Customers\Infrastructure\Persistence;

use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerRepository;
use App\Customers\Domain\Failure\CustomerNotFound;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineCustomerRepository implements CustomerRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Connection $connection,
    ) {
    }

    #[Override]
    public function get(CustomerId $id): Customer
    {
        return $this->entityManager->find(Customer::class, $id) ?? throw CustomerNotFound::withId($id);
    }

    #[Override]
    public function save(Customer $customer): void
    {
        $this->entityManager->persist($customer);
    }

    #[Override]
    public function exists(CustomerId $id): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM customers.customer WHERE id = :id',
            ['id' => $id->value],
        );
    }
}
