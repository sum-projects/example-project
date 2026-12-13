<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Controller;

use App\Delivery\Api\Deals\Request\LoseDealRequest;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Sales\Contracts\Command\LoseDeal;
use App\Shared\Application\CommandBus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/deals/{id}/lose', name: 'deals_lose', methods: ['POST'])]
final readonly class LoseDealController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[OA\Post(summary: 'Lose a deal', tags: ['Deals'])]
    #[ResourceIdInPath('deal')]
    #[OA\Response(response: 204, description: 'The deal is lost.')]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7, or the body is not JSON.')]
    #[ProblemResponse(404, 'No deal has this identifier.')]
    #[ProblemResponse(409, 'The deal is closed, or another request changed it first.')]
    #[ProblemResponse(415, 'The body is not declared as JSON.')]
    #[ProblemResponse(422, 'The reason is missing or invalid.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id, #[MapRequestPayload(acceptFormat: 'json')] LoseDealRequest $request): JsonReply
    {
        $this->commandBus->dispatch(new LoseDeal($id->value, $request->reason));

        return JsonReply::noContent();
    }
}
