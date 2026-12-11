<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class InvalidPersonName extends InvalidValue
{
    public const string CODE = 'invalid-person-name';

    // The message leaves the value out: it is personal data, and messages end up in logs.
    public static function becauseMalformed(): self
    {
        return new self(self::CODE, 'A first and a last name have 1 to 100 characters each, none of them a control character.');
    }
}
