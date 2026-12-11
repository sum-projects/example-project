<?php declare(strict_types=1);

namespace App\Shared\Domain\Failure;

final class InvalidEmail extends InvalidValue
{
    public const string CODE = 'invalid-email';

    public static function becauseMalformed(): self
    {
        return new self(self::CODE, 'The value is not a valid email address.');
    }
}
