<?php declare(strict_types=1);

namespace App\Tests\Functional\Customers;

use App\Customers\Application\Command\RegisterCustomerFromLead;
use App\Customers\Domain\Failure\CustomerAlreadyRegistered;
use App\Tests\Support\Customers\BlindableCustomerRepository;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\Customers\CustomersTestCase;
use App\Tests\Support\Leads\LeadConvertedMother;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Sql;

final class RegisterCustomerOnLeadConvertedTest extends CustomersTestCase
{
    public function test_a_lead_converted_event_received_from_the_customers_queue_registers_the_customer(): void
    {
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event());

        $view = $this->customer(LeadMother::CUSTOMER_ID);
        self::assertSame(LeadMother::CUSTOMER_ID, $view->id);
        self::assertSame(LeadMother::ID, $view->leadId);
        self::assertSame('Ada', $view->firstName);
        self::assertSame('Nowak', $view->lastName);
        self::assertSame('ada@example.com', $view->email);
        self::assertSame('Example Ltd', $view->companyName);
        self::assertSame('active', $view->status);
        self::assertSame(LeadMother::CLOSED_AT, $view->createdAt);
        self::assertSame(LeadMother::CLOSED_AT, $view->updatedAt);
    }

    public function test_a_lead_without_a_company_registers_a_customer_without_one(): void
    {
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event(companyName: null));

        self::assertNull($this->customer(LeadMother::CUSTOMER_ID)->companyName);
    }

    public function test_the_same_event_received_twice_leaves_one_customer(): void
    {
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event());
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event());

        self::assertSame(1, $this->customerCount());
    }

    public function test_an_event_received_again_does_not_undo_what_happened_to_the_customer_since(): void
    {
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event());
        $this->connection()->executeStatement("UPDATE customers.customer SET status = 'archived'");

        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event());

        self::assertSame('archived', $this->customer(LeadMother::CUSTOMER_ID)->status);
    }

    public function test_events_of_different_conversions_register_different_customers(): void
    {
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event(customerId: CustomerMother::ID));
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event(customerId: '0193a1b2-0000-7000-8000-0000000000c2'));

        self::assertSame(2, $this->customerCount());
    }

    public function test_registering_a_customer_publishes_no_integration_event(): void
    {
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event());

        self::assertSame(0, Sql::int($this->connection(), 'SELECT COUNT(*) FROM shared.outbox'));
    }

    public function test_a_duplicate_registration_that_slips_past_the_existence_check_is_a_customer_already_registered_failure(): void
    {
        $this->receiveFromTheCustomersQueue(LeadConvertedMother::event());
        $this->repository()->blind();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new RegisterCustomerFromLead(
            LeadMother::CUSTOMER_ID,
            LeadMother::ID,
            'Ada',
            'Nowak',
            LeadMother::EMAIL,
            null,
        )));

        self::assertInstanceOf(CustomerAlreadyRegistered::class, $refusal);
        self::assertSame('customer-already-registered', $refusal->failureCode);
        self::assertSame(1, $this->customerCount());
    }

    private function repository(): BlindableCustomerRepository
    {
        $repository = $this->service(BlindableCustomerRepository::class);
        self::assertInstanceOf(BlindableCustomerRepository::class, $repository);

        return $repository;
    }
}
