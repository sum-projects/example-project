<?php declare(strict_types=1);

namespace App\Customers\Domain\Failure;

use App\Shared\Domain\Failure\Conflict;

final class CustomerAlreadyRegistered extends Conflict
{
    public const string CODE = 'customer-already-registered';

    public static function byAConcurrentRegistration(): self
    {
        return new self(self::CODE, 'A customer with the identifier was registered at the same time.');
    }
}
