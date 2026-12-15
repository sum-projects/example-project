<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Controller;

use App\Delivery\Api\Leads\Response\LeadConversionResponse;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Leads\Contracts\Command\ConvertLead;
use App\Shared\Application\CommandBus;
use App\Shared\Application\UuidFactory;
use App\Shared\UserInterface\Http\Response\JsonReply;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}/convert', name: 'leads_convert', methods: ['POST'])]
final readonly class ConvertLeadController
{
    public function __construct(
        private CommandBus $commandBus,
        private UuidFactory $uuidFactory,
    ) {
    }

    #[OA\Post(
        summary: 'Convert a lead into a customer and a deal',
        description: 'The customer and the deal are created asynchronously, under the identifiers in the answer.',
        tags: ['Leads'],
    )]
    #[ResourceIdInPath('lead')]
    #[OA\Response(
        response: 202,
        description: 'The lead is converted; the customer and the deal follow.',
        content: new OA\JsonContent(ref: new Model(type: LeadConversionResponse::class)),
    )]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7.')]
    #[ProblemResponse(404, 'No lead has this identifier.')]
    #[ProblemResponse(409, 'The lead is not qualified, or another request changed it first.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id): JsonReply
    {
        $conversion = LeadConversionResponse::of(
            customerId: $this->uuidFactory->create(),
            dealId: $this->uuidFactory->create(),
        );

        $this->commandBus->dispatch(new ConvertLead($id->value, $conversion->customerId, $conversion->dealId));

        return JsonReply::accepted($conversion);
    }
}
