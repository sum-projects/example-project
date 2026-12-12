<?php declare(strict_types=1);

namespace App\Tests\Support;

abstract class CommittingApiTestCase extends ApiTestCase
{
    private const array QUEUES = ['crm.customers', 'crm.sales'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->console('shared:messaging:setup');
        $this->emptyTheModulesOfTheFlow();
        $this->recreateTheDealsIndex();
    }

    protected function tearDown(): void
    {
        $this->emptyTheModulesOfTheFlow();
        $this->recreateTheDealsIndex();

        parent::tearDown();
    }

    protected function rollsBackEachTest(): bool
    {
        return false;
    }

    protected function broker(): Broker
    {
        $url = $_SERVER['RABBITMQ_URL'] ?? null;
        self::assertIsString($url);

        return new Broker($url);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function failedRows(): array
    {
        return $this->connection()->fetchAllAssociative('SELECT * FROM shared.failed_message ORDER BY id');
    }

    private function emptyTheModulesOfTheFlow(): void
    {
        $this->connection()->executeStatement('DELETE FROM sales.deal');
        $this->connection()->executeStatement('DELETE FROM customers.customer');
        $this->connection()->executeStatement('DELETE FROM leads.lead');
        $this->connection()->executeStatement('DELETE FROM shared.outbox');
        $this->connection()->executeStatement('DELETE FROM shared.failed_message');

        $broker = $this->broker();
        $broker->removeDelayedMessages();
        foreach (self::QUEUES as $queue) {
            $broker->purge($queue);
        }
    }
}
