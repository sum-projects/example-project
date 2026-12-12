<?php declare(strict_types=1);

namespace App\Customers\Contracts\Query;

final readonly class CustomerList
{
    /**
     * @param list<CustomerView> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }
}
