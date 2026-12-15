<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use DateTimeImmutable;

final readonly class DealAdvanced implements DealEvent
{
    public function __construct(
        public DealId $dealId,
        public DealStage $stage,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
