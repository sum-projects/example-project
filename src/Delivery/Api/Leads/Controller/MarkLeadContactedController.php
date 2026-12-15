<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Controller;

use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Leads\Contracts\Command\MarkLeadContacted;
use App\Shared\Application\CommandBus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}/contact', name: 'leads_contact', methods: ['POST'])]
final readonly class MarkLeadContactedController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[OA\Post(summary: 'Mark a lead as contacted', tags: ['Leads'])]
    #[ResourceIdInPath('lead')]
    #[OA\Response(response: 204, description: 'The lead is contacted.')]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7.')]
    #[ProblemResponse(404, 'No lead has this identifier.')]
    #[ProblemResponse(409, 'The lead is not new or has no owner, or another request changed it first.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id): JsonReply
    {
        $this->commandBus->dispatch(new MarkLeadContacted($id->value));

        return JsonReply::noContent();
    }
}
