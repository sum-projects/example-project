<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Contracts\Query\DealView;

final readonly class DealViewMother
{
    public static function withId(
        string $id,
        string $stage = 'discovery',
        string $customerId = DealMother::CUSTOMER_ID,
        string $ownerId = DealMother::OWNER_ID,
    ): DealView {
        return new DealView(
            id: $id,
            customerId: $customerId,
            leadId: DealMother::LEAD_ID,
            title: DealMother::TITLE,
            valueAmount: DealMother::VALUE_AMOUNT,
            valueCurrency: DealMother::VALUE_CURRENCY->value,
            stage: $stage,
            ownerId: $ownerId,
            lossReason: null,
            createdAt: DealMother::OPENED_AT,
            updatedAt: DealMother::OPENED_AT,
            closedAt: null,
        );
    }
}
