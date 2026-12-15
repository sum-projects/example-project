<?php declare(strict_types=1);

namespace App\Delivery\Api\OpenApi;

use App\Delivery\Api\ProblemDetails\Problem;
use Attribute;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class ProblemResponse extends OA\Response
{
    public function __construct(int $status, string $description)
    {
        parent::__construct(
            response: $status,
            description: $description,
            content: new OA\MediaType(
                mediaType: 'application/problem+json',
                schema: new OA\Schema(ref: new Model(type: Problem::class)),
            ),
        );
    }
}
