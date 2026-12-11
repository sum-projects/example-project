<?php declare(strict_types=1);

namespace App\Leads\Domain\Failure;

use App\Leads\Domain\LeadId;
use App\Shared\Domain\Failure\NotFound;

final class LeadNotFound extends NotFound
{
    public const string CODE = 'lead-not-found';

    public static function withId(LeadId $id): self
    {
        return new self(self::CODE, \sprintf('No lead has the identifier "%s".', $id->value));
    }
}
