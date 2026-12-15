<?php declare(strict_types=1);

namespace App\Leads\Domain\Event;

use App\Leads\Domain\LeadId;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\Money;
use DateTimeImmutable;

final readonly class LeadQualified implements DomainEvent
{
    public function __construct(
        public LeadId $leadId,
        public Money $estimatedValue,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
