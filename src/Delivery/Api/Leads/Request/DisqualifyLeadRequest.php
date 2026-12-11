<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

use OpenApi\Attributes as OA;

final readonly class DisqualifyLeadRequest
{
    public function __construct(
        #[OA\Property(maxLength: 500, minLength: 1, example: 'No budget this year.')]
        public string $reason,
    ) {
    }
}
