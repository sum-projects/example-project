<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Messaging;

use App\Sales\Application\Projection\DealProjectionDue;
use App\Shared\Infrastructure\Messaging\IntegrationEventMap;
use Override;

final readonly class SalesMessageNames implements IntegrationEventMap
{
    #[Override]
    public function events(): array
    {
        return [
            'sales.deal_projection_due.v1' => DealProjectionDue::class,
        ];
    }
}
