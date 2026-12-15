<?php declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Failure\InvalidIdentifier;
use Stringable;

abstract readonly class Identifier implements Stringable
{
    private const string UUID_V7_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    final private function __construct(public string $value)
    {
    }

    final public static function fromString(string $value): static
    {
        $canonicalLowerCase = strtolower($value);

        if (!static::accepts($canonicalLowerCase)) {
            throw static::refusal();
        }

        return new static($canonicalLowerCase);
    }

    final public function __toString(): string
    {
        return $this->value;
    }

    final public function equals(self $other): bool
    {
        return $other::class === static::class && $other->value === $this->value;
    }

    protected static function accepts(string $canonicalLowerCase): bool
    {
        return 1 === preg_match(self::UUID_V7_PATTERN, $canonicalLowerCase);
    }

    protected static function refusal(): InvalidIdentifier
    {
        return InvalidIdentifier::becauseNotAUuidV7();
    }
}
