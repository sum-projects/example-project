<?php declare(strict_types=1);

namespace App\Delivery\Api\OpenApi;

use Attribute;
use OpenApi\Attributes as OA;

#[Attribute(Attribute::TARGET_METHOD)]
final class ResourceIdInPath extends OA\PathParameter
{
    public function __construct(string $resource)
    {
        parent::__construct(
            name: 'id',
            description: \sprintf('The identifier of the %s, a UUID v7.', $resource),
            required: true,
            schema: new OA\Schema(type: 'string', format: 'uuid', pattern: UuidV7::PATTERN),
            example: UuidV7::EXAMPLE,
        );
    }
}
