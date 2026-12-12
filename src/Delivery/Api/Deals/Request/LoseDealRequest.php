<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Request;

use OpenApi\Attributes as OA;

final readonly class LoseDealRequest
{
    public function __construct(
        #[OA\Property(maxLength: 500, minLength: 1, example: 'The customer chose another supplier.')]
        public string $reason,
    ) {
    }
}
