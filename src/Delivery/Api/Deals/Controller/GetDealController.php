<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Controller;

use App\Delivery\Api\Deals\Response\DealResponse;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\GetDeal;
use App\Shared\Application\QueryBus;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/deals/{id}', name: 'deals_get', methods: ['GET'])]
final readonly class GetDealController
{
    public function __construct(private QueryBus $queryBus)
    {
    }

    #[OA\Get(summary: 'Get a deal', tags: ['Deals'])]
    #[ResourceIdInPath('deal')]
    #[OA\Response(response: 200, description: 'The deal.', content: new OA\JsonContent(ref: new Model(type: DealResponse::class)))]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7.')]
    #[ProblemResponse(404, 'No deal has this identifier.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id): DealResponse
    {
        return DealResponse::fromView($this->queryBus->ask(new GetDeal($id->value), DealView::class));
    }
}
