<?php declare(strict_types=1);

namespace App\Delivery\Api\Customers\Controller;

use App\Customers\Contracts\Query\CustomerList;
use App\Customers\Contracts\Query\ListCustomers;
use App\Delivery\Api\Customers\Request\ListCustomersRequest;
use App\Delivery\Api\Customers\Response\CustomerListResponse;
use App\Delivery\Api\OpenApi\ProblemResponse;
use App\Delivery\Api\OpenApi\UnauthorizedResponse;
use App\Shared\Application\QueryBus;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/customers', name: 'customers_list', methods: ['GET'])]
final readonly class ListCustomersController
{
    public function __construct(private QueryBus $queryBus)
    {
    }

    #[OA\Get(summary: 'List customers, newest first', tags: ['Customers'])]
    #[OA\Response(
        response: 200,
        description: 'A page of the customers that match the filter. A page past the last one is empty and still carries the total.',
        content: new OA\JsonContent(ref: new Model(type: CustomerListResponse::class)),
    )]
    #[ProblemResponse(422, 'The filter or the paging is invalid.')]
    #[UnauthorizedResponse]
    public function __invoke(#[MapQueryString] ListCustomersRequest $request = new ListCustomersRequest()): CustomerListResponse
    {
        $list = $this->queryBus->ask(
            new ListCustomers(
                status: $request->status,
                page: $request->page,
                perPage: $request->perPage,
            ),
            CustomerList::class,
        );

        return CustomerListResponse::fromList($list);
    }
}
