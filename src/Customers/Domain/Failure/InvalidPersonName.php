<?php declare(strict_types=1);

namespace App\Customers\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class InvalidPersonName extends InvalidValue
{
    public const string CODE = 'invalid-person-name';

    public static function becauseMalformed(): self
    {
        return new self(self::CODE, 'A first and a last name have 1 to 100 characters each, none of them a control character.');
    }
}
