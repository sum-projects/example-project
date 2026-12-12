<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Sales\Domain\DealStage;
use App\Shared\Domain\Failure\Conflict;

final class DealNotInNegotiation extends Conflict
{
    public const string CODE = 'deal-not-in-negotiation';

    public static function becauseInStage(DealStage $stage): self
    {
        return new self(self::CODE, \sprintf('Only a deal in negotiation can be won; the deal is in stage "%s".', $stage->value));
    }
}
