<?php declare(strict_types=1);

namespace App\Sales\Application\Command;

final readonly class OpenDealFromLead
{
    public function __construct(
        public string $dealId,
        public string $customerId,
        public string $leadId,
        public ?string $companyName,
        public string $firstName,
        public string $lastName,
        public string $ownerId,
        public int $valueAmount,
        public string $valueCurrency,
    ) {
    }
}
