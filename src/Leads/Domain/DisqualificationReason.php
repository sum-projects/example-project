<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Leads\Domain\Failure\InvalidDisqualificationReason;

final readonly class DisqualificationReason
{
    private const int MAX_LENGTH = 500;

    public string $value;

    public function __construct(string $value)
    {
        // Trimming replaces bytes that are not UTF-8 with question marks, so they are looked for first.
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw InvalidDisqualificationReason::becauseMalformed();
        }

        $trimmed = mb_trim($value);

        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_LENGTH || 1 === preg_match('/[^\P{Cc}\t\r\n]/u', $trimmed)) {
            throw InvalidDisqualificationReason::becauseMalformed();
        }

        $this->value = $trimmed;
    }

    public function equals(self $other): bool
    {
        return $other->value === $this->value;
    }
}
