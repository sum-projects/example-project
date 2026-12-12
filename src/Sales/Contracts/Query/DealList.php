<?php declare(strict_types=1);

namespace App\Sales\Contracts\Query;

final readonly class DealList
{
    /**
     * @param list<DealView> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }
}
