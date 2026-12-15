<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Request;

use App\Delivery\Api\OpenApi\Uuid;
use App\Delivery\Api\OpenApi\UuidV7;
use OpenApi\Attributes as OA;

final readonly class ListDealsRequest
{
    public function __construct(
        #[OA\Property(enum: ['discovery', 'proposal', 'negotiation', 'won', 'lost'])]
        public ?string $stage = null,
        #[OA\Property(format: 'uuid', pattern: UuidV7::PATTERN)]
        public ?string $customerId = null,
        #[OA\Property(format: 'uuid', pattern: Uuid::PATTERN)]
        public ?string $ownerId = null,
        #[OA\Property(maximum: 1_000_000, minimum: 1)]
        public int $page = 1,
        #[OA\Property(maximum: 100, minimum: 1)]
        public int $perPage = 20,
    ) {
    }
}
