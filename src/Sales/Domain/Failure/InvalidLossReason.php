<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class InvalidLossReason extends InvalidValue
{
    public const string CODE = 'invalid-loss-reason';

    public static function becauseMalformed(): self
    {
        return new self(self::CODE, 'A loss reason has 1 to 500 characters, none of them a control character other than a tab or a line break.');
    }
}
