<?php declare(strict_types=1);

namespace App\Customers\Contracts\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ArchiveCustomer
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $customerId,
    ) {
    }
}
