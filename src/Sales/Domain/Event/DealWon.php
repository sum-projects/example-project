<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\DealId;
use App\Shared\Domain\DomainEvent;

final readonly class DealWon implements DomainEvent
{
    public function __construct(
        public DealId $dealId,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
