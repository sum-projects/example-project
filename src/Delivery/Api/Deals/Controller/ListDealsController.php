<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Controller;

use App\Delivery\Api\Deals\Request\ListDealsRequest;
use App\Delivery\Api\Deals\Response\DealListResponse;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\ListDeals;
use App\Shared\Application\QueryBus;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/deals', name: 'deals_list', methods: ['GET'])]
final readonly class ListDealsController
{
    public function __construct(private QueryBus $queryBus)
    {
    }

    #[OA\Get(summary: 'List deals, newest first', tags: ['Deals'])]
    #[OA\Response(
        response: 200,
        description: 'A page of the deals that match the filters. A page past the last one is empty and still carries the total. The list is a projection and lags behind writes by moments, so a deal may show up later, or in an older state, than in GET /deals/{id}, which is always current.',
        content: new OA\JsonContent(ref: new Model(type: DealListResponse::class)),
    )]
    #[ProblemResponse(422, 'A filter or the paging is invalid.')]
    #[UnauthorizedResponse]
    public function __invoke(#[MapQueryString] ListDealsRequest $request = new ListDealsRequest()): DealListResponse
    {
        $list = $this->queryBus->ask(
            new ListDeals(
                stage: $request->stage,
                customerId: $request->customerId,
                ownerId: $request->ownerId,
                page: $request->page,
                perPage: $request->perPage,
            ),
            DealList::class,
        );

        return DealListResponse::fromList($list);
    }
}
