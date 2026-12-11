<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Type;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Money;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\SerializationFailed;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;

/**
 * Money in one `jsonb` column, as {"amount": 150000, "currency": "EUR"} (ADR 0021).
 */
final class MoneyType extends Type
{
    public const string NAME = 'money';

    #[\Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getJsonbTypeDeclarationSQL($column);
    }

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof Money) {
            throw InvalidType::new($value, self::NAME, [Money::class, 'null']);
        }

        try {
            return json_encode(['amount' => $value->amount, 'currency' => $value->currency->value], \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw SerializationFailed::new($value, 'json', $e->getMessage(), $e);
        }
    }

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Money
    {
        if (null === $value) {
            return null;
        }

        if (\is_resource($value)) {
            $value = stream_get_contents($value);
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['string', 'null']);
        }

        try {
            $data = json_decode($value, true, 8, \JSON_THROW_ON_ERROR);
            if (!\is_array($data) || !\is_int($data['amount'] ?? null) || !\is_string($data['currency'] ?? null)) {
                throw new \UnexpectedValueException('Expected an object with an integer "amount" and a string "currency".');
            }

            return new Money($data['amount'], Currency::fromCode($data['currency']));
        } catch (\JsonException|\UnexpectedValueException|Failure $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
