<?php declare(strict_types=1);

namespace App\Shared\Domain\Failure;

final class InvalidIdentifier extends InvalidValue
{
    public const string CODE = 'invalid-identifier';

    public static function becauseNotAUuidV7(): self
    {
        return new self(self::CODE, 'The identifier is not a UUID v7.');
    }

    public static function becauseNotAUuid(): self
    {
        return new self(self::CODE, 'The identifier is not a UUID.');
    }
}
