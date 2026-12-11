<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Delivery\Api\Leads\Request\AssignLeadOwnerRequest;
use App\Delivery\Api\ResourceId;
use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}/assign', name: 'leads_assign', methods: ['POST'])]
final readonly class AssignLeadOwnerController
{
    public function __construct(private CommandBus $commands)
    {
    }

    public function __invoke(ResourceId $id, #[MapRequestPayload(acceptFormat: 'json')] AssignLeadOwnerRequest $request): Response
    {
        $this->commands->dispatch(new AssignLeadOwner($id->value, $request->ownerId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
