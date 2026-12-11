<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Delivery\Api\Leads\Request\DisqualifyLeadRequest;
use App\Delivery\Api\ResourceId;
use App\Leads\Contracts\Command\DisqualifyLead;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}/disqualify', name: 'leads_disqualify', methods: ['POST'])]
final readonly class DisqualifyLeadController
{
    public function __construct(private CommandBus $commands)
    {
    }

    public function __invoke(ResourceId $id, #[MapRequestPayload(acceptFormat: 'json')] DisqualifyLeadRequest $request): Response
    {
        $this->commands->dispatch(new DisqualifyLead($id->value, $request->reason));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
