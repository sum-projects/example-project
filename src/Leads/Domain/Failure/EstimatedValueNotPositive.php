<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class EstimatedValueNotPositive extends InvalidValue
{
    public const string CODE = 'estimated-value-not-positive';

    public static function becauseZeroOrLess(): self
    {
        return new self(self::CODE, 'The estimated value of a qualified lead must be greater than zero.');
    }
}
