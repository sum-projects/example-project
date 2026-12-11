<?php declare(strict_types=1);

namespace App\Leads\Contracts\Query;

final readonly class LeadView
{
    /**
     * @param string $createdAt ISO 8601 in UTC, to the second: 2026-11-14T10:00:00Z
     * @param string $updatedAt in the same form
     */
    public function __construct(
        public string $id,
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $companyName,
        public string $source,
        public string $status,
        public ?string $ownerId,
        public ?int $estimatedValueAmount,
        public ?string $estimatedValueCurrency,
        public ?string $disqualificationReason,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }
}
