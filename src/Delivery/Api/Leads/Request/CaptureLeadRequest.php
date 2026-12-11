<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

use OpenApi\Attributes as OA;

final readonly class CaptureLeadRequest
{
    public function __construct(
        #[OA\Property(maxLength: 100, minLength: 1, example: 'Ada')]
        public string $firstName,
        #[OA\Property(maxLength: 100, minLength: 1, example: 'Nowak')]
        public string $lastName,
        #[OA\Property(format: 'email', maxLength: 254, example: 'ada@example.com')]
        public string $email,
        #[OA\Property(enum: ['website', 'referral', 'event', 'cold_call', 'other'], example: 'website')]
        public string $source,
        #[OA\Property(maxLength: 200, minLength: 1, example: 'Example Ltd')]
        public ?string $companyName = null,
    ) {
    }
}
