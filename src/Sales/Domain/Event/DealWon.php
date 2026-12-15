<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\DealId;
use DateTimeImmutable;

final readonly class DealWon implements DealEvent
{
    public function __construct(
        public DealId $dealId,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
