<?php declare(strict_types=1);

namespace App\Customers\Application\Command;

final readonly class RegisterCustomerFromLead
{
    public function __construct(
        public string $customerId,
        public string $leadId,
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $companyName,
    ) {
    }
}
