<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

/**
 * Every filter is optional, and a request without a query string reads the defaults.
 */
final readonly class ListLeadsRequest
{
    public function __construct(
        public ?string $status = null,
        public ?string $ownerId = null,
        public ?string $source = null,
        public int $page = 1,
        public int $perPage = 20,
    ) {
    }
}
