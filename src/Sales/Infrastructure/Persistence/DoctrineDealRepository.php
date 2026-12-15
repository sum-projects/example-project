<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence;

use App\Sales\Domain\Deal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealRepository;
use App\Sales\Domain\Failure\DealNotFound;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineDealRepository implements DealRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Connection $connection,
    ) {
    }

    #[Override]
    public function get(DealId $id): Deal
    {
        return $this->entityManager->find(Deal::class, $id) ?? throw DealNotFound::withId($id);
    }

    #[Override]
    public function save(Deal $deal): void
    {
        $this->entityManager->persist($deal);
    }

    #[Override]
    public function exists(DealId $id): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM sales.deal WHERE id = :id',
            ['id' => $id->value],
        );
    }
}
