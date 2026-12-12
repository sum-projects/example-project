<?php declare(strict_types=1);

namespace App\Customers\Domain;

use App\Customers\Domain\Failure\InvalidCompanyName;

final readonly class CompanyName
{
    private const int MAX_LENGTH = 200;

    private const string ANY_CONTROL_CHARACTER = '/\p{Cc}/u';

    public string $value;

    public function __construct(string $value)
    {
        $trimmed = mb_trim(self::wellFormedUtf8($value));

        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_LENGTH || 1 === preg_match(self::ANY_CONTROL_CHARACTER, $trimmed)) {
            throw InvalidCompanyName::becauseMalformed();
        }

        $this->value = $trimmed;
    }

    public function equals(self $other): bool
    {
        return $other->value === $this->value;
    }

    private static function wellFormedUtf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : throw InvalidCompanyName::becauseMalformed();
    }
}
