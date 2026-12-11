<?php declare(strict_types=1);

namespace App\Tests\Fixture\Persistence;

use App\Shared\Domain\Failure\Conflict;

final class AuditEntryRepeated extends Conflict
{
    public const string CODE = 'audit-entry-repeated';

    public static function once(): self
    {
        return new self(self::CODE, 'The audit has this entry already.');
    }
}
