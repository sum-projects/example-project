<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Leads\Domain\Failure\InvalidDisqualificationReason;

final readonly class DisqualificationReason
{
    private const int MAX_LENGTH = 500;

    private const string CONTROL_CHARACTER_OTHER_THAN_TAB_OR_LINE_BREAK = '/[^\P{Cc}\t\r\n]/u';

    public string $value;

    public function __construct(string $value)
    {
        $trimmed = mb_trim(self::wellFormedUtf8($value));

        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_LENGTH || 1 === preg_match(self::CONTROL_CHARACTER_OTHER_THAN_TAB_OR_LINE_BREAK, $trimmed)) {
            throw InvalidDisqualificationReason::becauseMalformed();
        }

        $this->value = $trimmed;
    }

    public function equals(self $other): bool
    {
        return $other->value === $this->value;
    }

    private static function wellFormedUtf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : throw InvalidDisqualificationReason::becauseMalformed();
    }
}
