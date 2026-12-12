<?php declare(strict_types=1);

namespace App\Customers\Application\Query;

use App\Customers\Contracts\Query\CustomerView;
use App\Customers\Contracts\Query\GetCustomer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\Failure\CustomerNotFound;
use App\Shared\Application\QueryHandler;

final readonly class GetCustomerHandler implements QueryHandler
{
    public function __construct(private CustomerReadModel $customers)
    {
    }

    public function __invoke(GetCustomer $query): CustomerView
    {
        $id = CustomerId::fromString($query->customerId);

        return $this->customers->find($id->value) ?? throw CustomerNotFound::withId($id);
    }
}
