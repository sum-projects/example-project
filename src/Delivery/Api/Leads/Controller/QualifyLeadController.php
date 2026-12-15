<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Controller;

use App\Delivery\Api\Leads\Request\QualifyLeadRequest;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\ProblemDetails\ProblemDetailsListener;
use App\Delivery\Api\Resource\ResourceId;
use App\Leads\Contracts\Command\QualifyLead;
use App\Shared\Application\CommandBus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route(
    '/leads/{id}/qualify',
    name: 'leads_qualify',
    methods: ['POST'],
    defaults: [ProblemDetailsListener::VIOLATION_PROPERTIES => [
        'estimatedValueAmount' => 'estimatedValue.amount',
        'estimatedValueCurrency' => 'estimatedValue.currency',
    ]],
)]
final readonly class QualifyLeadController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[OA\Post(summary: 'Qualify a lead with its estimated value', tags: ['Leads'])]
    #[ResourceIdInPath('lead')]
    #[OA\Response(response: 204, description: 'The lead is qualified.')]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7, or the body is not JSON.')]
    #[ProblemResponse(404, 'No lead has this identifier.')]
    #[ProblemResponse(409, 'The lead is not contacted, or another request changed it first.')]
    #[ProblemResponse(415, 'The body is not declared as JSON.')]
    #[ProblemResponse(422, 'The estimated value is missing or invalid, or its currency is unknown.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id, #[MapRequestPayload(acceptFormat: 'json')] QualifyLeadRequest $request): JsonReply
    {
        $this->commandBus->dispatch(new QualifyLead(
            leadId: $id->value,
            estimatedValueAmount: $request->estimatedValue->amount,
            estimatedValueCurrency: $request->estimatedValue->currency,
        ));

        return JsonReply::noContent();
    }
}
