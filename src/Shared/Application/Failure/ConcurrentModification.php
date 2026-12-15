<?php declare(strict_types=1);

namespace App\Shared\Application\Failure;

use App\Shared\Domain\Failure\Conflict;
use Throwable;

final class ConcurrentModification extends Conflict
{
    public const string CODE = 'concurrent-modification';

    public static function duringWrite(?Throwable $previous = null): self
    {
        return new self(self::CODE, 'The aggregate was changed by another write.', $previous);
    }
}
