<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Shared\Domain\Failure\Conflict;

final class LeadEmailAlreadyTaken extends Conflict
{
    public const string CODE = 'lead-email-already-taken';

    public static function byAnotherLead(): self
    {
        return new self(self::CODE, 'Another lead that is not closed has the same email address.');
    }
}
