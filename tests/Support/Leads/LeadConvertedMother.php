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
    ): LeadConvertedV1 {
        return new LeadConvertedV1(
            leadId: $leadId,
            customerId: $customerId,
            dealId: LeadMother::DEAL_ID,
            firstName: 'Ada',
            lastName: 'Nowak',
            email: $email,
            companyName: $companyName,
            ownerId: LeadMother::OWNER_ID,
            estimatedValueAmount: 150000,
            estimatedValueCurrency: 'EUR',
            occurredAt: LeadMother::CLOSED_AT,
        );
    }
}
