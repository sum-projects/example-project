<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class InvalidDisqualificationReason extends InvalidValue
{
    public const string CODE = 'invalid-disqualification-reason';

    public static function becauseMalformed(): self
    {
        return new self(self::CODE, 'A disqualification reason has 1 to 500 characters, none of them a control character other than a tab or a line break.');
    }
}
