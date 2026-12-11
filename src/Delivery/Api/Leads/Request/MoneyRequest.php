<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

use OpenApi\Attributes as OA;

final readonly class MoneyRequest
{
    public function __construct(
        #[OA\Property(description: 'In minor units.', format: 'int64', maximum: \PHP_INT_MAX, minimum: 1, example: 150000)]
        public int $amount,
        #[OA\Property(description: 'An active ISO 4217 code.', pattern: '^[A-Z]{3}$', example: 'EUR')]
        public string $currency,
    ) {
    }
}
