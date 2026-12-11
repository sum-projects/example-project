<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Delivery\Api\JsonApiResponse;
use App\Delivery\Api\Leads\Request\CaptureLeadRequest;
use App\Leads\Contracts\Command\CaptureLead;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Factory\UuidFactory;

#[AsController]
#[Route('/leads', name: 'leads_capture', methods: ['POST'])]
final readonly class CaptureLeadController
{
    public function __construct(
        private CommandBus $commands,
        private UuidFactory $uuids,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(#[MapRequestPayload(acceptFormat: 'json')] CaptureLeadRequest $request): JsonApiResponse
    {
        $id = $this->uuids->create()->toRfc4122();

        $this->commands->dispatch(new CaptureLead(
            $id,
            $request->firstName,
            $request->lastName,
            $request->email,
            $request->companyName,
            $request->source,
        ));

        return new JsonApiResponse(
            ['id' => $id],
            Response::HTTP_CREATED,
            ['Location' => $this->urls->generate('api_leads_get', ['id' => $id])],
        );
    }
}
