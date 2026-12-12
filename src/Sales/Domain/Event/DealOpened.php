<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\CustomerId;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealTitle;
use App\Sales\Domain\LeadId;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;

final readonly class DealOpened implements DomainEvent
{
    public function __construct(
        public DealId $dealId,
        public CustomerId $customerId,
        public LeadId $leadId,
        public DealTitle $title,
        public Money $value,
        public SalesRepId $ownerId,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
