<?php declare(strict_types=1);

namespace App\Customers\Domain;

use App\Customers\Domain\Failure\InvalidPersonName;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class PersonName
{
    private const int MAX_LENGTH = 100;

    private const string ANY_CONTROL_CHARACTER = '/\p{Cc}/u';

    #[ORM\Column(type: 'string', length: 100)]
    public string $firstName;

    #[ORM\Column(type: 'string', length: 100)]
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
        $trimmed = mb_trim(self::wellFormedUtf8($value));

        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_LENGTH || 1 === preg_match(self::ANY_CONTROL_CHARACTER, $trimmed)) {
            throw InvalidPersonName::becauseMalformed();
        }

        return $trimmed;
    }

    private static function wellFormedUtf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : throw InvalidPersonName::becauseMalformed();
    }
}
