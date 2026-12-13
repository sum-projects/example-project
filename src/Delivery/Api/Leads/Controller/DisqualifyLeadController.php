<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Controller;

use App\Delivery\Api\Leads\Request\DisqualifyLeadRequest;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Leads\Contracts\Command\DisqualifyLead;
use App\Shared\Application\CommandBus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}/disqualify', name: 'leads_disqualify', methods: ['POST'])]
final readonly class DisqualifyLeadController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[OA\Post(summary: 'Disqualify a lead', tags: ['Leads'])]
    #[ResourceIdInPath('lead')]
    #[OA\Response(response: 204, description: 'The lead is disqualified.')]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7, or the body is not JSON.')]
    #[ProblemResponse(404, 'No lead has this identifier.')]
    #[ProblemResponse(409, 'The lead is closed, or another request changed it first.')]
    #[ProblemResponse(415, 'The body is not declared as JSON.')]
    #[ProblemResponse(422, 'The reason is missing or invalid.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id, #[MapRequestPayload(acceptFormat: 'json')] DisqualifyLeadRequest $request): JsonReply
    {
        $this->commandBus->dispatch(new DisqualifyLead($id->value, $request->reason));

        return JsonReply::noContent();
    }
}
