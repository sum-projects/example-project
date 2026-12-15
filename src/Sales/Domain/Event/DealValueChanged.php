<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\DealId;
use App\Shared\Domain\Money;
use DateTimeImmutable;

final readonly class DealValueChanged implements DealEvent
{
    public function __construct(
        public DealId $dealId,
        public Money $value,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
