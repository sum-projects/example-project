<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Sales\Domain\DealStage;
use App\Shared\Domain\Failure\Conflict;

final class DealAlreadyClosed extends Conflict
{
    public const string CODE = 'deal-already-closed';

    public static function becauseInStage(DealStage $stage): self
    {
        return new self(self::CODE, \sprintf('A closed deal cannot be changed; the deal is in stage "%s".', $stage->value));
    }
}
