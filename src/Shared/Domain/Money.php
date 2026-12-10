<?php declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Failure\CurrencyMismatch;

/*
 * The amount is in minor units and may be zero or negative: whether a value has to
 * be positive is a rule of the aggregate that holds it.
 */
final readonly class Money
{
    public function __construct(
        public int $amount,
        public Currency $currency,
    ) {
    }

    public function add(self $other): self
    {
        $this->guardSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->guardSameCurrency($other);

        return new self($this->amount - $other->amount, $this->currency);
    }

    /**
     * @return int<-1, 1> negative when this amount is the smaller one, zero when both are the same
     */
    public function compareTo(self $other): int
    {
        $this->guardSameCurrency($other);

        return $this->amount <=> $other->amount;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    public function equals(self $other): bool
    {
        return $other->amount === $this->amount && $other->currency === $this->currency;
    }

    private function guardSameCurrency(self $other): void
    {
        if ($other->currency !== $this->currency) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }
}
