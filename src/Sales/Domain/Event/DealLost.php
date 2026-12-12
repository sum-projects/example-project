<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\DealId;
use App\Sales\Domain\LossReason;
use App\Shared\Domain\DomainEvent;

final readonly class DealLost implements DomainEvent
{
    public function __construct(
        public DealId $dealId,
        public LossReason $reason,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
