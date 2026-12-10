<?php declare(strict_types=1);

namespace App\Shared\Domain\Failure;

final class UnknownCurrency extends InvalidValue
{
    public const string CODE = 'unknown-currency';

    public static function becauseNotInIso4217(): self
    {
        return new self(self::CODE, 'The currency is not an active ISO 4217 code.');
    }
}
