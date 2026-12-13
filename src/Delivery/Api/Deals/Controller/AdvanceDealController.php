<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Controller;

use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Sales\Contracts\Command\AdvanceDeal;
use App\Shared\Application\CommandBus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/deals/{id}/advance', name: 'deals_advance', methods: ['POST'])]
final readonly class AdvanceDealController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[OA\Post(summary: 'Advance a deal to the next stage', tags: ['Deals'])]
    #[ResourceIdInPath('deal')]
    #[OA\Response(response: 204, description: 'The deal is advanced.')]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7.')]
    #[ProblemResponse(404, 'No deal has this identifier.')]
    #[ProblemResponse(409, 'The deal is closed or already in negotiation, or another request changed it first.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id): JsonReply
    {
        $this->commandBus->dispatch(new AdvanceDeal($id->value));

        return JsonReply::noContent();
    }
}
