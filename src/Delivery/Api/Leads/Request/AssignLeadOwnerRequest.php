<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

use App\Delivery\Api\OpenApi\UuidV7;
use OpenApi\Attributes as OA;

final readonly class AssignLeadOwnerRequest
{
    public function __construct(
        #[OA\Property(description: 'The sales representative, a UUID v7.', format: 'uuid', pattern: UuidV7::PATTERN, example: UuidV7::EXAMPLE)]
        public string $ownerId,
    ) {
    }
}
