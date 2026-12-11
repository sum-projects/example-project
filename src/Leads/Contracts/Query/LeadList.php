<?php declare(strict_types=1);

namespace App\Leads\Contracts\Query;

final readonly class LeadList
{
    /**
     * @param list<LeadView> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }
}
