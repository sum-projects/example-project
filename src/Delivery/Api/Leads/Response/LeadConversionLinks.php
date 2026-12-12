<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Response;

use OpenApi\Attributes as OA;

final readonly class LeadConversionLinks
{
    public function __construct(
        #[OA\Property(description: 'Answers 404 until the customer has been registered from the conversion event.')]
        public string $customer,
        #[OA\Property(description: 'Answers 404 until the deal has been opened from the conversion event; until the Sales module exists no deal is opened.')]
        public string $deal,
    ) {
    }
}
