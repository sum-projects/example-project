<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Leads\Domain\LeadStatus;
use App\Shared\Domain\Failure\Conflict;

final class LeadNotNew extends Conflict
{
    public const string CODE = 'lead-not-new';

    public static function becauseInStatus(LeadStatus $status): self
    {
        return new self(self::CODE, \sprintf('Only a new lead can be marked contacted; the lead is in status "%s".', $status->value));
    }
}
