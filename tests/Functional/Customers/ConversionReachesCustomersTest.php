<?php declare(strict_types=1);

namespace App\Tests\Functional\Customers;

use App\Leads\Contracts\Command\ConvertLead;
use App\Leads\Domain\LeadStatus;
use App\Tests\Support\Customers\CustomersThroughTheBus;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsThroughTheBus;
use App\Tests\Support\MessagingTestCase;
use PHPUnit\Framework\Attributes\After;

final class ConversionReachesCustomersTest extends MessagingTestCase
{
    use CustomersThroughTheBus;
    use LeadsThroughTheBus;

    private const string CUSTOMERS_QUEUE = 'crm.customers';

    protected function setUp(): void
    {
        $this->startMessagingTest();
        $this->emptyTheModulesOfTheFlow();
    }

    #[After]
    protected function cleanUpTheModulesOfTheFlow(): void
    {
        $this->emptyTheModulesOfTheFlow();
    }

    public function test_converting_a_lead_registers_a_customer_through_the_outbox_the_relay_the_broker_and_the_consumer(): void
    {
        $leadId = $this->leadInStatus(LeadStatus::Qualified);
        $this->commands()->dispatch(new ConvertLead($leadId, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));
        self::assertSame(0, $this->customerCount(), 'Nothing has left the process yet.');

        $this->consume('outbox', 1);
        self::assertSame(0, $this->customerCount(), 'The relay runs no handler.');

        $this->consume('customers', 1);

        $customer = $this->customer(LeadMother::CUSTOMER_ID);
        self::assertSame($leadId, $customer->leadId);
        self::assertSame('Ada', $customer->firstName);
        self::assertSame('Nowak', $customer->lastName);
        self::assertSame('ada@example.com', $customer->email);
        self::assertSame('Example Ltd', $customer->companyName);
        self::assertSame('active', $customer->status);
    }

    public function test_the_consumed_event_is_gone_from_the_queue_and_the_outbox_and_nothing_failed(): void
    {
        $leadId = $this->leadInStatus(LeadStatus::Qualified);
        $this->commands()->dispatch(new ConvertLead($leadId, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));
        $this->consume('outbox', 1);
        $this->consume('customers', 1);

        self::assertSame([], $this->failedRows());
        self::assertTrue($this->broker()->isEmpty(self::CUSTOMERS_QUEUE));
        self::assertSame(1, $this->customerCount());
    }

    private function emptyTheModulesOfTheFlow(): void
    {
        $this->connection()->executeStatement('DELETE FROM sales.deal');
        $this->connection()->executeStatement('DELETE FROM customers.customer');
        $this->connection()->executeStatement('DELETE FROM leads.lead');
        $this->connection()->executeStatement('DELETE FROM shared.outbox');
        $this->broker()->purge(self::CUSTOMERS_QUEUE);
        $this->broker()->purge('crm.sales');
    }
}
