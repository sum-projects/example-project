<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Type;

use App\Sales\Domain\DealTitle;
use App\Shared\Domain\Failure\Failure;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;
use Override;

final class DealTitleType extends Type
{
    private const string NAME = 'sales_deal_title';

    #[Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => 255] + $column);
    }

    #[Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof DealTitle) {
            throw InvalidType::new($value, self::NAME, [DealTitle::class, 'null']);
        }

        return $value->value;
    }

    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?DealTitle
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['string', 'null']);
        }

        try {
            return new DealTitle($value);
        } catch (Failure $failure) {
            throw ValueNotConvertible::new($value, self::NAME, $failure->getMessage(), $failure);
        }
    }
}
