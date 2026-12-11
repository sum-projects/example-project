<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Leads\Domain\LeadStatus;
use App\Shared\Domain\Failure\Conflict;

final class LeadAlreadyClosed extends Conflict
{
    public const string CODE = 'lead-already-closed';

    public static function becauseInStatus(LeadStatus $status): self
    {
        return new self(self::CODE, \sprintf('A closed lead cannot be changed; the lead is in status "%s".', $status->value));
    }
}
