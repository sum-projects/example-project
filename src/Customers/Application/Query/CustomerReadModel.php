<?php declare(strict_types=1);

namespace App\Customers\Application\Query;

use App\Customers\Contracts\Query\CustomerList;
use App\Customers\Contracts\Query\CustomerView;
use App\Customers\Contracts\Query\ListCustomers;

interface CustomerReadModel
{
    public function find(string $customerId): ?CustomerView;

    public function list(ListCustomers $query): CustomerList;
}
