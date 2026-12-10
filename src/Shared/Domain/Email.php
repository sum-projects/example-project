<?php declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Failure\InvalidEmail;

final readonly class Email
{
    public string $value;

    public function __construct(string $value)
    {
        $normalised = $value |> trim(...) |> strtolower(...);

        // The filter accepts a quoted local part, which would give one mailbox a second spelling.
        if (str_contains($normalised, '"') || false === filter_var($normalised, \FILTER_VALIDATE_EMAIL)) {
            throw InvalidEmail::becauseMalformed();
        }

        $this->value = $normalised;
    }

    public function equals(self $other): bool
    {
        return $other->value === $this->value;
    }
}
