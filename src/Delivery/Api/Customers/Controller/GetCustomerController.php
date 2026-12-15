<?php declare(strict_types=1);

namespace App\Delivery\Api\Customers\Controller;

use App\Customers\Contracts\Query\CustomerView;
use App\Customers\Contracts\Query\GetCustomer;
use App\Delivery\Api\Customers\Response\CustomerResponse;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\ResourceIdInPath;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Delivery\Api\Resource\ResourceId;
use App\Shared\Application\QueryBus;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/customers/{id}', name: 'customers_get', methods: ['GET'])]
final readonly class GetCustomerController
{
    public function __construct(private QueryBus $queryBus)
    {
    }

    #[OA\Get(summary: 'Get a customer', tags: ['Customers'])]
    #[ResourceIdInPath('customer')]
    #[OA\Response(response: 200, description: 'The customer.', content: new OA\JsonContent(ref: new Model(type: CustomerResponse::class)))]
    #[ProblemResponse(400, 'The identifier in the path is not a UUID v7.')]
    #[ProblemResponse(404, 'No customer has this identifier.')]
    #[UnauthorizedResponse]
    public function __invoke(ResourceId $id): CustomerResponse
    {
        return CustomerResponse::fromView($this->queryBus->ask(new GetCustomer($id->value), CustomerView::class));
    }
}
