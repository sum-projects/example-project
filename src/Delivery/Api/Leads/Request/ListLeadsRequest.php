<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

use App\Delivery\Api\OpenApi\Uuid;
use OpenApi\Attributes as OA;

final readonly class ListLeadsRequest
{
    public function __construct(
        #[OA\Property(enum: ['new', 'contacted', 'qualified', 'converted', 'disqualified'])]
        public ?string $status = null,
        #[OA\Property(format: 'uuid', pattern: Uuid::PATTERN)]
        public ?string $ownerId = null,
        #[OA\Property(enum: ['website', 'referral', 'event', 'cold_call', 'other'])]
        public ?string $source = null,
        #[OA\Property(maximum: 1_000_000, minimum: 1)]
        public int $page = 1,
        #[OA\Property(maximum: 100, minimum: 1)]
        public int $perPage = 20,
    ) {
    }
}
