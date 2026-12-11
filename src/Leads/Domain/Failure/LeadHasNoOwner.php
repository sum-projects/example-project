<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Shared\Domain\Failure\Conflict;

final class LeadHasNoOwner extends Conflict
{
    public const string CODE = 'lead-has-no-owner';

    public static function becauseNoneAssigned(): self
    {
        return new self(self::CODE, 'Only a lead with an owner can be marked contacted.');
    }
}
