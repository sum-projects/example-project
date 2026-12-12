<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Leads\Contracts\Command\ConvertLead;
use App\Leads\Domain\LeadStatus;
use App\Tests\Support\Customers\CustomersThroughTheBus;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsThroughTheBus;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\SalesThroughTheBus;
use PHPUnit\Framework\Attributes\After;

final class ConversionReachesSalesTest extends MessagingTestCase
{
    use CustomersThroughTheBus;
    use LeadsThroughTheBus;
    use SalesThroughTheBus;

    private const string CUSTOMERS_QUEUE = 'crm.customers';
    private const string SALES_QUEUE = 'crm.sales';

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

    public function test_converting_a_lead_opens_a_deal_through_the_outbox_the_relay_the_broker_and_the_consumer(): void
    {
        $leadId = $this->leadInStatus(LeadStatus::Qualified);
        $this->commands()->dispatch(new ConvertLead($leadId, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));
        self::assertSame(0, $this->dealCount(), 'Nothing has left the process yet.');

        $this->consume('outbox', 1);
        self::assertSame(0, $this->dealCount(), 'The relay runs no handler.');

        $this->consume('sales', 1);

        $deal = $this->deal(LeadMother::DEAL_ID);
        self::assertSame(LeadMother::CUSTOMER_ID, $deal->customerId);
        self::assertSame($leadId, $deal->leadId);
        self::assertSame('Example Ltd - initial deal', $deal->title);
        self::assertSame(150000, $deal->valueAmount);
        self::assertSame('EUR', $deal->valueCurrency);
        self::assertSame(LeadMother::OWNER_ID, $deal->ownerId);
        self::assertSame('discovery', $deal->stage);
    }

    public function test_the_consumed_event_is_gone_from_the_queue_and_the_outbox_and_nothing_failed(): void
    {
        $leadId = $this->leadInStatus(LeadStatus::Qualified);
        $this->commands()->dispatch(new ConvertLead($leadId, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));
        $this->consume('outbox', 1);
        $this->consume('sales', 1);

        self::assertSame([], $this->failedRows());
        self::assertTrue($this->broker()->isEmpty(self::SALES_QUEUE));
        self::assertSame(
            [DealsIndex::DEAL_PROJECTION_DUE],
            array_column($this->outboxMessages(), 'name'),
            'Only the request to project the new deal is left; the conversion has left the outbox.',
        );
    }

    public function test_the_broker_gives_each_of_the_two_modules_a_copy_of_the_conversion(): void
    {
        $leadId = $this->leadInStatus(LeadStatus::Qualified);
        $this->commands()->dispatch(new ConvertLead($leadId, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));
        $this->consume('outbox', 1);

        self::assertFalse($this->broker()->isEmpty(self::SALES_QUEUE));
        self::assertFalse($this->broker()->isEmpty(self::CUSTOMERS_QUEUE));
    }

    public function test_the_deal_is_opened_without_the_customer_having_been_registered(): void
    {
        $leadId = $this->leadInStatus(LeadStatus::Qualified);
        $this->commands()->dispatch(new ConvertLead($leadId, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));
        $this->consume('outbox', 1);

        $this->consume('sales', 1);

        self::assertSame(1, $this->dealCount());
        self::assertSame(0, $this->customerCount());
        self::assertFalse($this->broker()->isEmpty(self::CUSTOMERS_QUEUE), 'The copy of Customers waits for its consumer.');
    }

    private function emptyTheModulesOfTheFlow(): void
    {
        $this->connection()->executeStatement('DELETE FROM sales.deal');
        $this->connection()->executeStatement('DELETE FROM customers.customer');
        $this->connection()->executeStatement('DELETE FROM leads.lead');
        $this->connection()->executeStatement('DELETE FROM shared.outbox');
        $this->broker()->purge(self::CUSTOMERS_QUEUE);
        $this->broker()->purge(self::SALES_QUEUE);
    }
}
