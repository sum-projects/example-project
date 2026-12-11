<?php declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Failure\InvalidIdentifier;

/*
 * The base of every identifier. Each aggregate has its own final class, so the
 * identifier of one can never be passed, or compared equal, as that of another.
 */
abstract readonly class Identifier implements \Stringable
{
    // D keeps "$" from accepting a trailing newline.
    private const string UUID_V7_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    final private function __construct(public string $value)
    {
    }

    final public static function fromString(string $value): static
    {
        // RFC 9562: a UUID is written in lower case and read in either.
        $value = strtolower($value);

        if (1 !== preg_match(self::UUID_V7_PATTERN, $value)) {
            throw InvalidIdentifier::becauseNotAUuidV7();
        }

        return new static($value);
    }

    final public function __toString(): string
    {
        return $this->value;
    }

    final public function equals(self $other): bool
    {
        return $other::class === static::class && $other->value === $this->value;
    }
}
