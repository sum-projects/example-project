<?php declare(strict_types=1);

namespace App\Delivery\Api;

use Symfony\Component\Uid\UuidV7;

/**
 * The identifier of the resource that a path addresses, known to be a UUID v7 in lower case.
 */
final readonly class ResourceId
{
    private function __construct(public string $value)
    {
    }

    public static function tryFromString(string $value): ?self
    {
        return UuidV7::isValid($value) ? new self(strtolower($value)) : null;
    }
}
