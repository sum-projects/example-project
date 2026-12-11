<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Response;

use App\Leads\Contracts\Query\LeadList;

final readonly class LeadListResponse
{
    /**
     * @param list<LeadResponse> $items
     */
    private function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }

    public static function fromList(LeadList $list): self
    {
        return new self(
            items: array_map(LeadResponse::fromView(...), $list->items),
            page: $list->page,
            perPage: $list->perPage,
            total: $list->total,
        );
    }
}
