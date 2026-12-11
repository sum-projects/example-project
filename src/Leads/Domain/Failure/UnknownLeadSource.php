<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Shared\Domain\Failure\InvalidValue;

final class UnknownLeadSource extends InvalidValue
{
    public const string CODE = 'unknown-lead-source';

    public static function becauseNotListed(): self
    {
        return new self(self::CODE, 'The value is not one of the sources a lead can come from.');
    }
}
