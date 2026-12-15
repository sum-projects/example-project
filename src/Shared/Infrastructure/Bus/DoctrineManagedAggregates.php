<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\AggregateRoot;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Override;

final readonly class DoctrineManagedAggregates implements ManagedAggregates
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[Override]
    public function all(): array
    {
        $unitOfWork = $this->currentEntityManager()->getUnitOfWork();

        $aggregates = [];
        foreach ([...array_merge(...array_values($unitOfWork->getIdentityMap())), ...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityDeletions()] as $entity) {
            if ($entity instanceof AggregateRoot) {
                $aggregates[spl_object_id($entity)] = $entity;
            }
        }

        return array_values($aggregates);
    }

    private function currentEntityManager(): EntityManagerInterface
    {
        $manager = $this->registry->getManager();
        if (!$manager instanceof EntityManagerInterface) {
            throw new LogicException(\sprintf('The default manager is a %s, not an entity manager.', get_debug_type($manager)));
        }

        return $manager;
    }
}
