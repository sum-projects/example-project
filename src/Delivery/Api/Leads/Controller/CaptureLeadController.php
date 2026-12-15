<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Controller;

use App\Delivery\Api\Leads\Request\CaptureLeadRequest;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\CreatedResourceResponse;
use App\Leads\Contracts\Command\CaptureLead;
use App\Shared\Application\CommandBus;
use App\Shared\Application\UuidFactory;
use App\Shared\UserInterface\Http\Response\JsonReply;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AsController]
#[Route('/leads', name: 'leads_capture', methods: ['POST'])]
final readonly class CaptureLeadController
{
    public function __construct(
        private CommandBus $commandBus,
        private UuidFactory $uuidFactory,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[OA\Post(summary: 'Capture a lead', tags: ['Leads'])]
    #[OA\Response(
        response: 201,
        description: 'The lead was captured in status new.',
        headers: [new OA\Header(header: 'Location', description: 'The URL of the lead.', schema: new OA\Schema(type: 'string'))],
        content: new OA\JsonContent(ref: new Model(type: CreatedResourceResponse::class)),
    )]
    #[ProblemResponse(400, 'The body is not JSON.')]
    #[ProblemResponse(409, 'An open lead already has this email address.')]
    #[ProblemResponse(415, 'The body is not declared as JSON.')]
    #[ProblemResponse(422, 'A value is missing, of the wrong type or invalid.')]
    #[UnauthorizedResponse]
    public function __invoke(#[MapRequestPayload(acceptFormat: 'json')] CaptureLeadRequest $request): JsonReply
    {
        $leadId = $this->uuidFactory->create();

        $this->commandBus->dispatch(new CaptureLead(
            leadId: $leadId,
            firstName: $request->firstName,
            lastName: $request->lastName,
            email: $request->email,
            companyName: $request->companyName,
            source: $request->source,
        ));

        return JsonReply::created(
            new CreatedResourceResponse($leadId),
            $this->urlGenerator->generate('api_leads_get', ['id' => $leadId]),
        );
    }
}
