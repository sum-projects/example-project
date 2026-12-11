<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Leads\Domain\Failure\InvalidCompanyName;

final readonly class CompanyName
{
    private const int MAX_LENGTH = 200;

    public string $value;

    public function __construct(string $value)
    {
        // Trimming replaces bytes that are not UTF-8 with question marks, so they are looked for first.
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw InvalidCompanyName::becauseMalformed();
        }

        $trimmed = mb_trim($value);

        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_LENGTH || 1 === preg_match('/\p{Cc}/u', $trimmed)) {
            throw InvalidCompanyName::becauseMalformed();
        }

        $this->value = $trimmed;
    }

    public function equals(self $other): bool
    {
        return $other->value === $this->value;
    }
}
