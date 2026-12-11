<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Response;

use OpenApi\Attributes as OA;

final readonly class MoneyResponse
{
    public function __construct(
        #[OA\Property(description: 'In minor units.', example: 150000)]
        public int $amount,
        #[OA\Property(example: 'EUR')]
        public string $currency,
    ) {
    }
}
