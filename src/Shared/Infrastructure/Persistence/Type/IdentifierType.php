<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Type;

use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Identifier;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;

/**
 * An identifier in a native `uuid` column. A module extends this class for each of its identifiers
 * and names the class; the column holds nothing else, so a value that is not a UUID v7 is a defect
 * in the data.
 */
abstract class IdentifierType extends Type
{
    /**
     * @return class-string<Identifier>
     */
    abstract protected function identifierClass(): string;

    #[\Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getGuidTypeDeclarationSQL($column);
    }

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        $class = $this->identifierClass();
        if (!$value instanceof $class) {
            throw InvalidType::new($value, static::class, [$class, 'null']);
        }

        return $value->value;
    }

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Identifier
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, static::class, ['string', 'null']);
        }

        try {
            return $this->identifierClass()::fromString($value);
        } catch (Failure $failure) {
            throw ValueNotConvertible::new($value, static::class, $failure->getMessage(), $failure);
        }
    }
}
