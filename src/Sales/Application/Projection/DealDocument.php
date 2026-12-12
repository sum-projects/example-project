<?php declare(strict_types=1);

namespace App\Sales\Application\Projection;

final readonly class DealDocument
{
    public function __construct(
        public string $id,
        public string $customerId,
        public string $leadId,
        public string $title,
        public int $valueAmount,
        public string $valueCurrency,
        public string $stage,
        public string $ownerId,
        public ?string $lossReason,
        public string $createdAt,
        public string $updatedAt,
        public ?string $closedAt,
        public int $version,
    ) {
    }
}
