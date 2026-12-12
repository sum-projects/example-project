<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Sales\Contracts\Command\AdvanceDeal;
use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\ListDeals;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Sales\SalesThroughTheBus;
use PHPUnit\Framework\Attributes\After;

final class DealProjectionReachesTheIndexTest extends MessagingTestCase
{
    use SalesThroughTheBus;

    private const string SALES_QUEUE = 'crm.sales';
    private const int FIRST_ATTEMPT_AND_THREE_RETRIES = 4;

    protected function setUp(): void
    {
        $this->startMessagingTest();
        $this->emptyTheModulesOfTheFlow();
        $this->recreateTheDealsIndex();
    }

    #[After]
    protected function cleanUpTheModulesOfTheFlow(): void
    {
        $this->restoreEnvironment();
        $this->rebootKernel();
        $this->emptyTheModulesOfTheFlow();
        $this->recreateTheDealsIndex();
    }

    public function test_a_new_deal_reaches_the_list_through_the_outbox_the_relay_the_broker_and_the_consumer(): void
    {
        $id = $this->opened();
        self::assertSame([], $this->list()->items, 'Nothing has left the process yet.');

        $this->consume('outbox', 1);
        self::assertFalse($this->broker()->isEmpty(self::SALES_QUEUE), 'The queue of Sales is bound to the name of the private message.');
        self::assertSame([], $this->list()->items, 'The relay runs no handler.');

        $this->consume('sales', 1);
        $this->refreshTheDealsIndex();

        self::assertSame([$id], array_map(static fn ($view): string => $view->id, $this->list()->items));
        self::assertSame([], $this->failedRows());
        self::assertTrue($this->broker()->isEmpty(self::SALES_QUEUE));
    }

    public function test_a_change_of_a_deal_reaches_the_list_only_after_the_consumer_handled_its_message(): void
    {
        $id = $this->opened();
        $this->consume('outbox', 1);
        $this->consume('sales', 1);
        $this->refreshTheDealsIndex();

        $this->commands()->dispatch(new AdvanceDeal($id));
        $this->refreshTheDealsIndex();
        self::assertSame('discovery', $this->list()->items[0]->stage, 'The change waits in the outbox.');

        $this->consume('outbox', 1);
        $this->refreshTheDealsIndex();
        self::assertSame('discovery', $this->list()->items[0]->stage, 'The change waits in the queue.');

        $this->consume('sales', 1);
        $this->refreshTheDealsIndex();
        self::assertSame('proposal', $this->list()->items[0]->stage);
        self::assertSame([], $this->failedRows());
    }

    public function test_a_message_that_meets_an_unreachable_index_is_retried_beyond_the_ordinary_limit_and_is_not_failed(): void
    {
        $this->opened();
        $this->consume('outbox', 1);
        $this->pointAtClosedPort('ELASTICSEARCH_URL');
        $this->rebootKernel();

        $this->consume('sales', self::FIRST_ATTEMPT_AND_THREE_RETRIES, 30);

        self::assertSame([], $this->failedRows(), 'An ordinary failure would be parked after this many attempts.');
        self::assertSame(1, $this->broker()->messagesWaitingForRetryOrInQueue(self::SALES_QUEUE));
        $waiting = $this->broker()->take(self::SALES_QUEUE, 20);
        self::assertNotNull($waiting, 'The message came back from the delay queue.');
        self::assertSame((string) self::FIRST_ATTEMPT_AND_THREE_RETRIES, $waiting->headers['retry-count'], 'Four attempts ran, each failing.');
    }

    private function list(): DealList
    {
        return $this->queries()->ask(new ListDeals(), DealList::class);
    }

    private function emptyTheModulesOfTheFlow(): void
    {
        $this->connection()->executeStatement('DELETE FROM sales.deal');
        $this->connection()->executeStatement('DELETE FROM shared.outbox');
        $this->broker()->removeDelayedMessages();
        $this->broker()->purge(self::SALES_QUEUE);
    }
}
