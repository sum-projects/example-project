<?php declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Failure\InvalidEmail;

final readonly class Email
{
    public string $value;

    public function __construct(string $value)
    {
        $normalised = $value |> trim(...) |> strtolower(...);

        if (self::hasQuotedLocalPart($normalised) || false === filter_var($normalised, \FILTER_VALIDATE_EMAIL)) {
            throw InvalidEmail::becauseMalformed();
        }

        $this->value = $normalised;
    }

    public function equals(self $other): bool
    {
        return $other->value === $this->value;
    }

    private static function hasQuotedLocalPart(string $address): bool
    {
        return str_contains($address, '"');
    }
}
