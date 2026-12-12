<?php declare(strict_types=1);

namespace App\Customers\Contracts\Query;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetCustomer
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $customerId,
    ) {
    }
}
