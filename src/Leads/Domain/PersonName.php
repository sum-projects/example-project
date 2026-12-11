<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Leads\Domain\Failure\InvalidPersonName;

final readonly class PersonName
{
    private const int MAX_LENGTH = 100;

    public string $firstName;

    public string $lastName;

    public function __construct(string $firstName, string $lastName)
    {
        $this->firstName = self::normalise($firstName);
        $this->lastName = self::normalise($lastName);
    }

    public function equals(self $other): bool
    {
        return $other->firstName === $this->firstName && $other->lastName === $this->lastName;
    }

    private static function normalise(string $value): string
    {
        // Trimming replaces bytes that are not UTF-8 with question marks, so they are looked for first.
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw InvalidPersonName::becauseMalformed();
        }

        $trimmed = mb_trim($value);

        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_LENGTH || 1 === preg_match('/\p{Cc}/u', $trimmed)) {
            throw InvalidPersonName::becauseMalformed();
        }

        return $trimmed;
    }
}
