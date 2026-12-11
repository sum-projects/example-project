<?php declare(strict_types=1);

namespace App\Tests\Fixture\Persistence;

use App\Leads\Domain\Lead;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Stands for a second request that wrote the same lead between its load and its flush: just before
 * a flush that holds a lead whose owner is the sentinel, the version in the database moves on.
 */
#[AsDoctrineListener(event: Events::preFlush)]
final readonly class AnotherWriterChangesLeadWhenOwnerIsSentinel
{
    public const string SENTINEL_OWNER = '0193a1b2-0000-7000-8000-00000000dead';

    public function __construct(private Connection $connection)
    {
    }

    public function preFlush(PreFlushEventArgs $args): void
    {
        foreach ($args->getObjectManager()->getUnitOfWork()->getIdentityMap()[Lead::class] ?? [] as $lead) {
            if ($lead instanceof Lead && self::SENTINEL_OWNER === $lead->ownerId?->value) {
                $this->connection->executeStatement('UPDATE leads.lead SET version = version + 1 WHERE id = ?', [$lead->id->value]);
            }
        }
    }
}
