<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Controller;

use App\Delivery\Api\Leads\Request\ListLeadsRequest;
use App\Delivery\Api\Leads\Response\LeadListResponse;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Leads\Contracts\Query\LeadList;
use App\Leads\Contracts\Query\ListLeads;
use App\Shared\Application\QueryBus;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads', name: 'leads_list', methods: ['GET'])]
final readonly class ListLeadsController
{
    public function __construct(private QueryBus $queryBus)
    {
    }

    #[OA\Get(summary: 'List leads, newest first', tags: ['Leads'])]
    #[OA\Response(
        response: 200,
        description: 'A page of the leads that match every filter. A page past the last one is empty and still carries the total.',
        content: new OA\JsonContent(ref: new Model(type: LeadListResponse::class)),
    )]
    #[ProblemResponse(422, 'A filter or the paging is invalid.')]
    #[UnauthorizedResponse]
    public function __invoke(#[MapQueryString] ListLeadsRequest $request = new ListLeadsRequest()): LeadListResponse
    {
        $list = $this->queryBus->ask(
            new ListLeads(
                status: $request->status,
                ownerId: $request->ownerId,
                source: $request->source,
                page: $request->page,
                perPage: $request->perPage,
            ),
            LeadList::class,
        );

        return LeadListResponse::fromList($list);
    }
}
