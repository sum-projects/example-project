<?php declare(strict_types=1);

namespace App\Customers\Domain\Failure;

use App\Customers\Domain\CustomerId;
use App\Shared\Domain\Failure\NotFound;

final class CustomerNotFound extends NotFound
{
    public const string CODE = 'customer-not-found';

    public static function withId(CustomerId $id): self
    {
        return new self(self::CODE, \sprintf('No customer has the identifier "%s".', $id->value));
    }
}
