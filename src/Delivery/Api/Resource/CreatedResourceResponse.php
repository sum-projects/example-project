<?php declare(strict_types=1);

namespace App\Delivery\Api\Resource;

use App\Delivery\Api\OpenApi\UuidV7;
use OpenApi\Attributes as OA;

final readonly class CreatedResourceResponse
{
    public function __construct(
        #[OA\Property(format: 'uuid', pattern: UuidV7::PATTERN, example: UuidV7::EXAMPLE)]
        public string $id,
    ) {
    }
}
