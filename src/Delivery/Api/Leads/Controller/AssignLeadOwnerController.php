<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Controller;

use App\Delivery\Api\Leads\Request\AssignLeadOwnerRequest;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Shared\Application\CommandBus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}/assign', name: 'leads_assign', methods: ['POST'])]
final readonly class AssignLeadOwnerController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[OA\Post(summary: 'Assign an owner to a lead', tags: ['Leads'])]
    #[ResourceIdInPath('lead')]
    #[OA\Response(response: 204, description: 'The owner was assigned.')]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7, or the body is not JSON.')]
    #[ProblemResponse(404, 'No lead has this identifier.')]
    #[ProblemResponse(409, 'The lead is closed, or another request changed it first.')]
    #[ProblemResponse(415, 'The body is not declared as JSON.')]
    #[ProblemResponse(422, 'The owner is missing or not a UUID.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id, #[MapRequestPayload(acceptFormat: 'json')] AssignLeadOwnerRequest $request): JsonReply
    {
        $this->commandBus->dispatch(new AssignLeadOwner($id->value, $request->ownerId));

        return JsonReply::noContent();
    }
}
