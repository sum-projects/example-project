<?php declare(strict_types=1);

namespace App\Sales\Application\Command;

use App\Sales\Contracts\Command\WinDeal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

final readonly class WinDealHandler implements CommandHandler
{
    public function __construct(
        private DealRepository $deals,
        private Clock $clock,
    ) {
    }

    public function __invoke(WinDeal $command): void
    {
        $deal = $this->deals->get(DealId::fromString($command->dealId));
        $deal->win($this->clock);

        $this->deals->save($deal);
    }
}
