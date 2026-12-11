<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Type;

use App\Shared\Domain\Email;
use App\Shared\Domain\Failure\Failure;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;

final class EmailType extends Type
{
    public const string NAME = 'email';

    // The longest address that SMTP allows (RFC 5321).
    private const int LENGTH = 254;

    #[\Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => self::LENGTH] + $column);
    }

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof Email) {
            throw InvalidType::new($value, self::NAME, [Email::class, 'null']);
        }

        return $value->value;
    }

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Email
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['string', 'null']);
        }

        try {
            return new Email($value);
        } catch (Failure $failure) {
            // The message names no value: an address is personal data.
            throw ValueNotConvertible::new($value, self::NAME, $failure->getMessage(), $failure);
        }
    }
}
