<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Controller;

use App\Delivery\Api\Deals\Request\ChangeDealValueRequest;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\ProblemDetails\ProblemDetailsListener;
use App\Delivery\Api\Resource\ResourceId;
use App\Sales\Contracts\Command\ChangeDealValue;
use App\Shared\Application\CommandBus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route(
    '/deals/{id}/change-value',
    name: 'deals_change_value',
    methods: ['POST'],
    defaults: [ProblemDetailsListener::VIOLATION_PROPERTIES => [
        'valueAmount' => 'value.amount',
        'valueCurrency' => 'value.currency',
    ]],
)]
final readonly class ChangeDealValueController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[OA\Post(
        summary: 'Change the value of an open deal',
        description: 'The currency must stay the one of the deal; sending the value the deal already has changes nothing.',
        tags: ['Deals'],
    )]
    #[ResourceIdInPath('deal')]
    #[OA\Response(response: 204, description: 'The value of the deal is changed, or was already the given one.')]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7, or the body is not JSON.')]
    #[ProblemResponse(404, 'No deal has this identifier.')]
    #[ProblemResponse(409, 'The deal is closed, or another request changed it first.')]
    #[ProblemResponse(415, 'The body is not declared as JSON.')]
    #[ProblemResponse(422, 'The value is missing or invalid, its currency is unknown, or it differs from the currency of the deal.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id, #[MapRequestPayload(acceptFormat: 'json')] ChangeDealValueRequest $request): JsonReply
    {
        $this->commandBus->dispatch(new ChangeDealValue(
            dealId: $id->value,
            valueAmount: $request->value->amount,
            valueCurrency: $request->value->currency,
        ));

        return JsonReply::noContent();
    }
}
