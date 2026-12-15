<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Controller;

use App\Delivery\Api\Leads\Response\LeadResponse;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Leads\Contracts\Query\GetLead;
use App\Leads\Contracts\Query\LeadView;
use App\Shared\Application\QueryBus;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}', name: 'leads_get', methods: ['GET'])]
final readonly class GetLeadController
{
    public function __construct(private QueryBus $queryBus)
    {
    }

    #[OA\Get(summary: 'Get a lead', tags: ['Leads'])]
    #[ResourceIdInPath('lead')]
    #[OA\Response(response: 200, description: 'The lead.', content: new OA\JsonContent(ref: new Model(type: LeadResponse::class)))]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7.')]
    #[ProblemResponse(404, 'No lead has this identifier.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id): LeadResponse
    {
        return LeadResponse::fromView($this->queryBus->ask(new GetLead($id->value), LeadView::class));
    }
}
