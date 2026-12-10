<?php declare(strict_types=1);

namespace App\Shared\Domain\Failure;

final class InvalidEmail extends InvalidValue
{
    public const string CODE = 'invalid-email';

    // The message leaves the value out: it is personal data, and messages end up in logs.
    public static function becauseMalformed(): self
    {
        return new self(self::CODE, 'The value is not a valid email address.');
    }
}
