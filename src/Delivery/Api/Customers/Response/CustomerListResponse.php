<?php declare(strict_types=1);

namespace App\Delivery\Api\Customers\Response;

use App\Customers\Contracts\Query\CustomerList;

final readonly class CustomerListResponse
{
    /**
     * @param list<CustomerResponse> $items
     */
    private function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }

    public static function fromList(CustomerList $list): self
    {
        return new self(
            items: array_map(CustomerResponse::fromView(...), $list->items),
            page: $list->page,
            perPage: $list->perPage,
            total: $list->total,
        );
    }
}
