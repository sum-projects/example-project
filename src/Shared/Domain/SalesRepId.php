<?php declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Failure\InvalidIdentifier;

final readonly class SalesRepId extends Identifier
{
    private const string RFC_9562_UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    protected static function accepts(string $canonicalLowerCase): bool
    {
        return 1 === preg_match(self::RFC_9562_UUID_PATTERN, $canonicalLowerCase);
    }

    protected static function refusal(): InvalidIdentifier
    {
        return InvalidIdentifier::becauseNotAUuid();
    }
}
