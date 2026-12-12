<?php declare(strict_types=1);

namespace App\Sales\Domain\Event;

use App\Sales\Domain\DealId;
use App\Shared\Domain\DomainEvent;

interface DealEvent extends DomainEvent
{
    public DealId $dealId { get; }
}
