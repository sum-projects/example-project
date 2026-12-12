<?php declare(strict_types=1);

namespace App\Customers\Application\Query;

use App\Customers\Contracts\Query\CustomerList;
use App\Customers\Contracts\Query\ListCustomers;
use App\Shared\Application\QueryHandler;

final readonly class ListCustomersHandler implements QueryHandler
{
    public function __construct(private CustomerReadModel $customers)
    {
    }

    public function __invoke(ListCustomers $query): CustomerList
    {
        return $this->customers->list($query);
    }
}
