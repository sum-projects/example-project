<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Delivery\Api\JsonApiResponse;
use App\Delivery\Api\ResourceId;
use App\Leads\Contracts\Command\ConvertLead;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Factory\UuidFactory;

#[AsController]
#[Route('/leads/{id}/convert', name: 'leads_convert', methods: ['POST'])]
final readonly class ConvertLeadController
{
    public function __construct(
        private CommandBus $commands,
        private UuidFactory $uuids,
    ) {
    }

    public function __invoke(ResourceId $id): JsonApiResponse
    {
        $customerId = $this->uuids->create()->toRfc4122();
        $dealId = $this->uuids->create()->toRfc4122();

        $this->commands->dispatch(new ConvertLead($id->value, $customerId, $dealId));

        // The customer and the deal are created from the event; their routes come with their modules.
        return new JsonApiResponse([
            'customerId' => $customerId,
            'dealId' => $dealId,
            'links' => [
                'customer' => '/api/v1/customers/'.$customerId,
                'deal' => '/api/v1/deals/'.$dealId,
            ],
        ], Response::HTTP_ACCEPTED);
    }
}
