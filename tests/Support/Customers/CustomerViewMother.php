<?php declare(strict_types=1);

namespace App\Tests\Support\Customers;

use App\Customers\Contracts\Query\CustomerView;

final readonly class CustomerViewMother
{
    public static function withId(string $id, string $status = 'active'): CustomerView
    {
        return new CustomerView(
            id: $id,
            firstName: 'Ada',
            lastName: 'Nowak',
            email: CustomerMother::EMAIL,
            companyName: null,
            status: $status,
            leadId: CustomerMother::LEAD_ID,
            createdAt: CustomerMother::REGISTERED_AT,
            updatedAt: CustomerMother::REGISTERED_AT,
        );
    }
}
