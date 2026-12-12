<?php declare(strict_types=1);

namespace App\Customers\Domain\Failure;

use App\Shared\Domain\Failure\Conflict;

final class CustomerAlreadyArchived extends Conflict
{
    public const string CODE = 'customer-already-archived';

    public static function becauseArchivedBefore(): self
    {
        return new self(self::CODE, 'An archived customer cannot be archived again.');
    }
}
