<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Response;

use OpenApi\Attributes as OA;

final readonly class LeadConversionResponse
{
    private function __construct(
        #[OA\Property(format: 'uuid')]
        public string $customerId,
        #[OA\Property(format: 'uuid')]
        public string $dealId,
        public LeadConversionLinks $links,
    ) {
    }

    public static function of(string $customerId, string $dealId): self
    {
        return new self(
            customerId: $customerId,
            dealId: $dealId,
            links: new LeadConversionLinks(
                customer: '/api/v1/customers/'.$customerId,
                deal: '/api/v1/deals/'.$dealId,
            ),
        );
    }
}
