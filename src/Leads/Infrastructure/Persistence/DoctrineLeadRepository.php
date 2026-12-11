<?php declare(strict_types=1);

namespace App\Leads\Infrastructure\Persistence;

use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Never flushes: the command pipeline does, once it has collected the events of the aggregates.
 */
final readonly class DoctrineLeadRepository implements LeadRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    #[\Override]
    public function get(LeadId $id): Lead
    {
        return $this->entityManager->find(Lead::class, $id) ?? throw LeadNotFound::withId($id);
    }

    #[\Override]
    public function save(Lead $lead): void
    {
        $this->entityManager->persist($lead);
    }
}
