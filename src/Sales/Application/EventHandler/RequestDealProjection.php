<?php declare(strict_types=1);

namespace App\Sales\Application\EventHandler;

use App\Sales\Application\Projection\DealProjectionDue;
use App\Sales\Domain\Event\DealEvent;
use App\Shared\Application\EventBus;
use App\Shared\Application\EventHandler;

final readonly class RequestDealProjection implements EventHandler
{
    public function __construct(private EventBus $events)
    {
    }

    public function __invoke(DealEvent $event): void
    {
        $this->events->publish(new DealProjectionDue($event->dealId->value));
    }
}
