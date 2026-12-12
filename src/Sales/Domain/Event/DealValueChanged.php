<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\DealId;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\Money;

final readonly class DealValueChanged implements DomainEvent
{
    public function __construct(
        public DealId $dealId,
        public Money $value,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
