<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Contracts\Query\LeadView;

final readonly class LeadViewMother
{
    public static function withId(string $id, string $status = 'new'): LeadView
    {
        return new LeadView(
            id: $id,
            firstName: 'Ada',
            lastName: 'Nowak',
            email: 'ada@example.com',
            companyName: null,
            source: 'website',
            status: $status,
            ownerId: null,
            estimatedValueAmount: null,
            estimatedValueCurrency: null,
            disqualificationReason: null,
            createdAt: '2026-11-14T10:00:00Z',
            updatedAt: '2026-11-14T10:00:00Z',
        );
    }
}
