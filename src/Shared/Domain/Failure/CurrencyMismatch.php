<?php declare(strict_types=1);

namespace App\Shared\Domain\Failure;

use App\Shared\Domain\Currency;

final class CurrencyMismatch extends InvalidValue
{
    public const string CODE = 'currency-mismatch';

    public static function between(Currency $expected, Currency $given): self
    {
        return new self(self::CODE, \sprintf('An amount in %s was expected, %s was given.', $expected->value, $given->value));
    }
}
