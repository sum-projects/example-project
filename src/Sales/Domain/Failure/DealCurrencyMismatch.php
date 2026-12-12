<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\InvalidValue;

final class DealCurrencyMismatch extends InvalidValue
{
    public const string CODE = 'deal-currency-mismatch';

    public static function becauseDealIsIn(Currency $dealCurrency, Currency $givenCurrency): self
    {
        return new self(self::CODE, \sprintf(
            'The deal is in %s; its value cannot be changed to a value in %s.',
            $dealCurrency->value,
            $givenCurrency->value,
        ));
    }
}
