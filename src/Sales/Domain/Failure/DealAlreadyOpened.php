<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Shared\Domain\Failure\Conflict;

final class DealAlreadyOpened extends Conflict
{
    public const string CODE = 'deal-already-opened';

    public static function byAConcurrentOpening(): self
    {
        return new self(self::CODE, 'A deal with the identifier was opened at the same time.');
    }
}
