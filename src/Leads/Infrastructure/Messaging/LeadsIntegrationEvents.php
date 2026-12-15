<?php declare(strict_types=1);

namespace App\Leads\Infrastructure\Messaging;

use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Shared\Infrastructure\Messaging\IntegrationEventMap;
use Override;

final readonly class LeadsIntegrationEvents implements IntegrationEventMap
{
    #[Override]
    public function events(): array
    {
        return [
            'leads.lead_converted.v1' => LeadConvertedV1::class,
        ];
    }
}
