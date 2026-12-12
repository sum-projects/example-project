<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Contracts\Event\LeadConvertedV1;

final readonly class LeadConvertedMother
{
    public static function event(
        string $customerId = LeadMother::CUSTOMER_ID,
        string $leadId = LeadMother::ID,
        string $email = LeadMother::EMAIL,
        ?string $companyName = 'Example Ltd',
        string $dealId = LeadMother::DEAL_ID,
        string $ownerId = LeadMother::OWNER_ID,
        int $estimatedValueAmount = 150000,
        string $estimatedValueCurrency = 'EUR',
    ): LeadConvertedV1 {
        return new LeadConvertedV1(
            leadId: $leadId,
            customerId: $customerId,
            dealId: $dealId,
            firstName: 'Ada',
            lastName: 'Nowak',
            email: $email,
            companyName: $companyName,
            ownerId: $ownerId,
            estimatedValueAmount: $estimatedValueAmount,
            estimatedValueCurrency: $estimatedValueCurrency,
            occurredAt: LeadMother::CLOSED_AT,
        );
    }
}
