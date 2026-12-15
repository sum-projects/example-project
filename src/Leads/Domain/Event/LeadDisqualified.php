<?php declare(strict_types=1);

namespace App\Leads\Domain\Event;

use App\Leads\Domain\DisqualificationReason;
use App\Leads\Domain\LeadId;
use App\Shared\Domain\DomainEvent;
use DateTimeImmutable;

final readonly class LeadDisqualified implements DomainEvent
{
    public function __construct(
        public LeadId $leadId,
        public DisqualificationReason $reason,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
