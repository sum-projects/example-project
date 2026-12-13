<?php declare(strict_types=1);

namespace App\Delivery\Api\Customers\Controller;

use App\Customers\Contracts\Command\ArchiveCustomer;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Shared\Application\CommandBus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/customers/{id}/archive', name: 'customers_archive', methods: ['POST'])]
final readonly class ArchiveCustomerController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[OA\Post(summary: 'Archive a customer', tags: ['Customers'])]
    #[ResourceIdInPath('customer')]
    #[OA\Response(response: 204, description: 'The customer is archived.')]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7.')]
    #[ProblemResponse(404, 'No customer has this identifier.')]
    #[ProblemResponse(409, 'The customer is already archived, or another request changed it first.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id): JsonReply
    {
        $this->commandBus->dispatch(new ArchiveCustomer($id->value));

        return JsonReply::noContent();
    }
}
