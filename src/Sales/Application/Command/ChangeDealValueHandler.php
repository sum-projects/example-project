<?php declare(strict_types=1);

namespace App\Sales\Application\Command;

use App\Sales\Contracts\Command\ChangeDealValue;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;

final readonly class ChangeDealValueHandler implements CommandHandler
{
    public function __construct(
        private DealRepository $deals,
        private Clock $clock,
    ) {
    }

    public function __invoke(ChangeDealValue $command): void
    {
        $deal = $this->deals->get(DealId::fromString($command->dealId));
        $deal->changeValue(
            new Money($command->valueAmount, Currency::fromCode($command->valueCurrency)),
            $this->clock,
        );

        $this->deals->save($deal);
    }
}
