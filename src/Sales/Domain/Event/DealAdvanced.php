<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Shared\Domain\DomainEvent;

final readonly class DealAdvanced implements DomainEvent
{
    public function __construct(
        public DealId $dealId,
        public DealStage $stage,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
