<?php declare(strict_types=1);

namespace App\Customers\Contracts\Query;

final readonly class CustomerView
{
    public function __construct(
        public string $id,
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $companyName,
        public string $status,
        public string $leadId,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }
}
