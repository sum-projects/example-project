<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

final readonly class MoneyRequest
{
    public function __construct(
        public int $amount,
        public string $currency,
    ) {
    }
}
