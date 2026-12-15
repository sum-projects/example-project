<?php declare(strict_types=1);

namespace App\Leads\Domain\Event;

use App\Leads\Domain\LeadId;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\SalesRepId;
use DateTimeImmutable;

final readonly class LeadOwnerAssigned implements DomainEvent
{
    public function __construct(
        public LeadId $leadId,
        public SalesRepId $ownerId,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
