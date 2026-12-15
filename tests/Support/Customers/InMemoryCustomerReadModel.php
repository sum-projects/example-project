<?php declare(strict_types=1);

namespace App\Tests\Support\Customers;

use App\Customers\Application\Query\CustomerReadModel;
use App\Customers\Contracts\Query\CustomerList;
use App\Customers\Contracts\Query\CustomerView;
use App\Customers\Contracts\Query\ListCustomers;
use Override;

final readonly class InMemoryCustomerReadModel implements CustomerReadModel
{
    /** @var list<CustomerView> */
    private array $views;

    public function __construct(CustomerView ...$views)
    {
        $this->views = array_values($views);
    }

    #[Override]
    public function find(string $customerId): ?CustomerView
    {
        return array_find($this->views, static fn (CustomerView $view): bool => $view->id === $customerId);
    }

    #[Override]
    public function list(ListCustomers $query): CustomerList
    {
        $matching = array_values(array_filter(
            $this->views,
            static fn (CustomerView $view): bool => \in_array($query->status, [null, $view->status], true),
        ));

        return new CustomerList(
            \array_slice($matching, ($query->page - 1) * $query->perPage, $query->perPage),
            $query->page,
            $query->perPage,
            \count($matching),
        );
    }
}
