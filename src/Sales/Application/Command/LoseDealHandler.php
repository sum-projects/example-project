<?php declare(strict_types=1);

namespace App\Sales\Application\Command;

use App\Sales\Contracts\Command\LoseDeal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealRepository;
use App\Sales\Domain\LossReason;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

final readonly class LoseDealHandler implements CommandHandler
{
    public function __construct(
        private DealRepository $deals,
        private Clock $clock,
    ) {
    }

    public function __invoke(LoseDeal $command): void
    {
        $deal = $this->deals->get(DealId::fromString($command->dealId));
        $deal->lose(new LossReason($command->reason), $this->clock);

        $this->deals->save($deal);
    }
}
