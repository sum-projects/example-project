<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Delivery\Api\JsonApiResponse;
use App\Delivery\Api\ResourceId;
use App\Leads\Contracts\Query\GetLead;
use App\Leads\Contracts\Query\LeadView;
use App\Shared\Application\QueryBus;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}', name: 'leads_get', methods: ['GET'])]
final readonly class GetLeadController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function __invoke(ResourceId $id): JsonApiResponse
    {
        return new JsonApiResponse(LeadResponse::of($this->queries->ask(new GetLead($id->value), LeadView::class)));
    }
}
