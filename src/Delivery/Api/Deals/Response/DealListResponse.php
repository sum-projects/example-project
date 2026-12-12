<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Response;

use App\Sales\Contracts\Query\DealList;

final readonly class DealListResponse
{
    /**
     * @param list<DealResponse> $items
     */
    private function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }

    public static function fromList(DealList $list): self
    {
        return new self(
            items: array_map(DealResponse::fromView(...), $list->items),
            page: $list->page,
            perPage: $list->perPage,
            total: $list->total,
        );
    }
}
