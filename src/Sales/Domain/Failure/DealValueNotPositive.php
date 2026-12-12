<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class DealValueNotPositive extends InvalidValue
{
    public const string CODE = 'deal-value-not-positive';

    public static function becauseZeroOrLess(): self
    {
        return new self(self::CODE, 'The value of a deal must be greater than zero.');
    }
}
