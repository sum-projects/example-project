<?php declare(strict_types=1);

namespace App\Sales\Domain;

use App\Sales\Domain\Failure\InvalidDealTitle;

final readonly class DealTitle
{
    private const int MAX_LENGTH = 255;

    private const string ANY_CONTROL_CHARACTER = '/\p{Cc}/u';

    private const string INITIAL_DEAL_SUFFIX = ' - initial deal';

    public string $value;

    public function __construct(string $value)
    {
        $trimmed = mb_trim(self::wellFormedUtf8($value));

        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_LENGTH || 1 === preg_match(self::ANY_CONTROL_CHARACTER, $trimmed)) {
            throw InvalidDealTitle::becauseMalformed();
        }

        $this->value = $trimmed;
    }

    public static function initial(?string $companyName, string $firstName, string $lastName): self
    {
        $customerName = null === $companyName
            ? self::namePart($firstName).' '.self::namePart($lastName)
            : self::namePart($companyName);

        return new self($customerName.self::INITIAL_DEAL_SUFFIX);
    }

    public function equals(self $other): bool
    {
        return $other->value === $this->value;
    }

    private static function namePart(string $value): string
    {
        $trimmed = mb_trim(self::wellFormedUtf8($value));

        return '' === $trimmed ? throw InvalidDealTitle::becauseMalformed() : $trimmed;
    }

    private static function wellFormedUtf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : throw InvalidDealTitle::becauseMalformed();
    }
}
