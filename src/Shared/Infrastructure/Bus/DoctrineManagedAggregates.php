<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\AggregateRoot;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineManagedAggregates implements ManagedAggregates
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function all(): array
    {
        // Per call: a manager that a failed write closed is replaced by the transaction middleware.
        $manager = $this->registry->getManager();
        if (!$manager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('The default manager is a %s, not an entity manager.', get_debug_type($manager)));
        }

        $unitOfWork = $manager->getUnitOfWork();

        $aggregates = [];
        // A removed entity leaves the identity map when it is scheduled for removal, so the
        // scheduled removals are read as well. Insertions are normally in the map already.
        foreach ([...array_merge(...array_values($unitOfWork->getIdentityMap())), ...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityDeletions()] as $entity) {
            if ($entity instanceof AggregateRoot) {
                $aggregates[spl_object_id($entity)] = $entity;
            }
        }

        return array_values($aggregates);
    }
}
