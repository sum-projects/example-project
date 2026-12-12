<?php declare(strict_types=1);

namespace App\Delivery\Api\Customers\Request;

use OpenApi\Attributes as OA;

final readonly class ListCustomersRequest
{
    public function __construct(
        #[OA\Property(enum: ['active', 'archived'])]
        public ?string $status = null,
        #[OA\Property(maximum: 1_000_000, minimum: 1)]
        public int $page = 1,
        #[OA\Property(maximum: 100, minimum: 1)]
        public int $perPage = 20,
    ) {
    }
}
