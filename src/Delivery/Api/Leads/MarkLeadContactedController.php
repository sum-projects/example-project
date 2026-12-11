<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Delivery\Api\ResourceId;
use App\Leads\Contracts\Command\MarkLeadContacted;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/leads/{id}/contact', name: 'leads_contact', methods: ['POST'])]
final readonly class MarkLeadContactedController
{
    public function __construct(private CommandBus $commands)
    {
    }

    public function __invoke(ResourceId $id): Response
    {
        $this->commands->dispatch(new MarkLeadContacted($id->value));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
