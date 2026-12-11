<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Delivery\Api\JsonApiResponse;
use App\Delivery\Api\Leads\Request\ListLeadsRequest;
use App\Leads\Contracts\Query\LeadList;
use App\Leads\Contracts\Query\ListLeads;
use App\Shared\Application\QueryBus;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads', name: 'leads_list', methods: ['GET'])]
final readonly class ListLeadsController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function __invoke(#[MapQueryString] ListLeadsRequest $request = new ListLeadsRequest()): JsonApiResponse
    {
        $list = $this->queries->ask(
            new ListLeads($request->status, $request->ownerId, $request->source, $request->page, $request->perPage),
            LeadList::class,
        );

        return new JsonApiResponse([
            'items' => array_map(LeadResponse::of(...), $list->items),
            'page' => $list->page,
            'perPage' => $list->perPage,
            'total' => $list->total,
        ]);
    }
}
