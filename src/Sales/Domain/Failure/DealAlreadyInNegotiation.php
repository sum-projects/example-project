<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Shared\Domain\Failure\Conflict;

final class DealAlreadyInNegotiation extends Conflict
{
    public const string CODE = 'deal-already-in-negotiation';

    public static function becauseOnlyWonOrLostFromThere(): self
    {
        return new self(self::CODE, 'A deal in negotiation cannot be advanced; it is won or lost instead.');
    }
}
