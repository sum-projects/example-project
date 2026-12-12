<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class InvalidDealTitle extends InvalidValue
{
    public const string CODE = 'invalid-deal-title';

    public static function becauseMalformed(): self
    {
        return new self(self::CODE, 'A deal title has 1 to 255 characters, none of them a control character; an initial title needs the name of the customer.');
    }
}
