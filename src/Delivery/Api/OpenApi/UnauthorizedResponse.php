<?php declare(strict_types=1);

namespace App\Delivery\Api\OpenApi;

use App\Delivery\Api\ProblemDetails\Problem;
use Attribute;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[Attribute(Attribute::TARGET_METHOD)]
final class UnauthorizedResponse extends OA\Response
{
    public function __construct()
    {
        parent::__construct(
            response: 401,
            description: 'The request carries no valid access token.',
            headers: [
                new OA\Header(
                    header: 'WWW-Authenticate',
                    description: 'The challenge: Bearer realm="crm-api", with error="invalid_token" when a token was sent and refused.',
                    required: true,
                    schema: new OA\Schema(type: 'string'),
                ),
            ],
            content: new OA\MediaType(
                mediaType: 'application/problem+json',
                schema: new OA\Schema(ref: new Model(type: Problem::class)),
            ),
        );
    }
}
