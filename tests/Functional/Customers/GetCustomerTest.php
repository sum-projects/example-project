<?php declare(strict_types=1);

namespace App\Tests\Functional\Customers;

use App\Customers\Domain\Failure\CustomerNotFound;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Customers\CustomersTestCase;
use App\Tests\Support\Leads\LeadMother;

final class GetCustomerTest extends CustomersTestCase
{
    public function test_a_customer_is_answered_with_its_view(): void
    {
        $id = $this->registered(email: 'ada@example.com');

        $view = $this->customer($id);

        self::assertSame($id, $view->id);
        self::assertSame('ada@example.com', $view->email);
        self::assertSame('active', $view->status);
        self::assertSame(LeadMother::CLOSED_AT, $view->createdAt);
    }

    public function test_a_customer_is_found_by_an_identifier_in_upper_case(): void
    {
        $id = $this->registered();

        self::assertSame($id, $this->customer(strtoupper($id))->id);
    }

    public function test_a_customer_nobody_registered_is_not_found_and_not_null(): void
    {
        $refusal = $this->refusal(fn () => $this->customer($this->uuid()));

        self::assertInstanceOf(CustomerNotFound::class, $refusal);
        self::assertSame('customer-not-found', $refusal->failureCode);
    }

    public function test_an_identifier_that_is_no_uuid_v7_is_a_validation_failure(): void
    {
        self::assertInstanceOf(ValidationFailed::class, $this->refusal(fn () => $this->customer('not-an-id')));
    }
}
