<?php declare(strict_types=1);

namespace App\Delivery\Api\Resource;

use Symfony\Component\Uid\UuidV7;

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
