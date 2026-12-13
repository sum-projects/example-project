<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

use App\Delivery\Api\OpenApi\Uuid;
use OpenApi\Attributes as OA;

final readonly class AssignLeadOwnerRequest
{
    public function __construct(
        #[OA\Property(description: 'The sales representative, a UUID, as the identity provider issues it.', format: 'uuid', pattern: Uuid::PATTERN, example: Uuid::EXAMPLE)]
        public string $ownerId,
    ) {
    }
}
