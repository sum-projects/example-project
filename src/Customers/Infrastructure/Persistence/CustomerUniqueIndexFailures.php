<?php declare(strict_types=1);

namespace App\Customers\Infrastructure\Persistence;

use App\Customers\Domain\Failure\CustomerAlreadyRegistered;
use App\Shared\Infrastructure\Bus\UniqueIndexFailures;
use Override;

final readonly class CustomerUniqueIndexFailures implements UniqueIndexFailures
{
    #[Override]
    public function failures(): array
    {
        return [
            'customer_pkey' => CustomerAlreadyRegistered::byAConcurrentRegistration(...),
        ];
    }
}
