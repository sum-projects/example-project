<?php declare(strict_types=1);

namespace App\Leads\Infrastructure\Persistence\Type;

use App\Leads\Domain\CompanyName;
use App\Shared\Domain\Failure\Failure;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;

/**
 * A nullable value object, so not an embeddable (ADR 0021): one VARCHAR(200) column.
 */
final class CompanyNameType extends Type
{
    private const string NAME = 'leads_company_name';

    #[\Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => 200] + $column);
    }

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof CompanyName) {
            throw InvalidType::new($value, self::NAME, [CompanyName::class, 'null']);
        }

        return $value->value;
    }

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?CompanyName
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['string', 'null']);
        }

        try {
            return new CompanyName($value);
        } catch (Failure $failure) {
            throw ValueNotConvertible::new($value, self::NAME, $failure->getMessage(), $failure);
        }
    }
}
