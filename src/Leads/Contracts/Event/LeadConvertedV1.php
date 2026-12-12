<?php declare(strict_types=1);

namespace App\Leads\Contracts\Event;

final readonly class LeadConvertedV1
{
    public function __construct(
        public string $leadId,
        public string $customerId,
        public string $dealId,
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $companyName,
        public string $ownerId,
        public int $estimatedValueAmount,
        public string $estimatedValueCurrency,
        public string $occurredAt,
    ) {
    }
}
