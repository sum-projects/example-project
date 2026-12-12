<?php declare(strict_types=1);

namespace App\Customers\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class InvalidCompanyName extends InvalidValue
{
    public const string CODE = 'invalid-company-name';

    public static function becauseMalformed(): self
    {
        return new self(self::CODE, 'A company name has 1 to 200 characters, none of them a control character.');
    }
}
