<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Support\MessagingTestCase;
use Symfony\Component\HttpClient\HttpClient;

final class TopologySetupTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_the_setup_command_runs_twice_without_error(): void
    {
        $first = $this->console('shared:messaging:setup');
        $second = $this->console('shared:messaging:setup');

        self::assertSame(0, $first->getStatusCode());
        self::assertSame(0, $second->getStatusCode());
    }

    public function test_the_setup_command_leaves_the_tables_and_rows_of_the_outbox_alone(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $columns = $this->columnsOfTheSharedSchema();
        $rows = $this->outboxRows();

        $this->console('shared:messaging:setup');
        $this->console('shared:messaging:setup');

        self::assertSame($columns, $this->columnsOfTheSharedSchema());
        self::assertSame($rows, $this->outboxRows());
    }

    public function test_the_exchange_of_the_events_has_no_queue_bound_except_the_one_of_the_fixture_consumer(): void
    {
        $this->console('shared:messaging:setup');

        $bindings = $this->bindingsOfTheEventsExchange();

        self::assertSame(['crm.tests'], $bindings['queues']);
        self::assertSame(['tests.note_stats.v1', 'tests.note_written.v1'], $bindings['routingKeys']);
    }

    public function test_one_transport_that_cannot_be_set_up_is_named_alone_and_the_others_are_set_up(): void
    {
        $broker = $this->broker();
        // The broker holds a queue of the same name with other arguments: it refuses the declaration of `tests`.
        $broker->delete('queues', 'crm.tests');
        $broker->delete('exchanges', 'crm.events');
        $broker->declareClassicQueue('crm.tests');

        try {
            $this->console('shared:messaging:setup');
            self::fail('The declaration of crm.tests should have been refused.');
        } catch (\RuntimeException $failure) {
            self::assertStringContainsString('tests (', $failure->getMessage());
            self::assertStringNotContainsString('events (', $failure->getMessage());
            self::assertStringNotContainsString('failed', $failure->getMessage());
        } finally {
            $broker->delete('queues', 'crm.tests');
        }

        self::assertTrue($broker->exists('exchanges', 'crm.events'), 'The transport that could be set up was not.');
        self::assertTrue($broker->exists('exchanges', 'crm.delays'));
    }

    public function test_the_topology_is_whole_again_after_a_refused_declaration_is_removed(): void
    {
        $broker = $this->broker();
        $broker->delete('queues', 'crm.tests');
        $broker->declareClassicQueue('crm.tests');
        try {
            $this->console('shared:messaging:setup');
        } catch (\RuntimeException) {
            // Expected.
        }
        $broker->delete('queues', 'crm.tests');
        // The broker closed the channel of the refused declaration; a new run is a new process.
        $this->rebootKernel();

        $this->console('shared:messaging:setup');

        self::assertTrue($broker->exists('queues', 'crm.tests'));
    }

    /**
     * @return list<string>
     */
    private function columnsOfTheSharedSchema(): array
    {
        /** @var list<string> $columns */
        $columns = $this->connection()->fetchFirstColumn(
            "SELECT table_name || '.' || column_name || ':' || data_type || ':' || is_nullable FROM information_schema.columns WHERE table_schema = 'shared' ORDER BY table_name, ordinal_position",
        );

        return $columns;
    }

    /**
     * The bindings the broker reports for the exchange, through its management API.
     *
     * @return array{queues: list<string>, routingKeys: list<string>}
     */
    private function bindingsOfTheEventsExchange(): array
    {
        $url = parse_url(\is_string($_SERVER['RABBITMQ_URL'] ?? null) ? $_SERVER['RABBITMQ_URL'] : '');
        self::assertIsArray($url);

        $response = HttpClient::create()->request('GET', sprintf('http://%s:15672/api/exchanges/app_test/crm.events/bindings/source', $url['host'] ?? 'rabbitmq'), [
            'auth_basic' => [rawurldecode($url['user'] ?? ''), rawurldecode($url['pass'] ?? '')],
            'timeout' => 5,
        ]);
        /** @var list<array{destination: string, destination_type: string, routing_key: string}> $bindings */
        $bindings = $response->toArray();

        $queues = [];
        $keys = [];
        foreach ($bindings as $binding) {
            if ('queue' === $binding['destination_type']) {
                $queues[$binding['destination']] = true;
                $keys[$binding['routing_key']] = true;
            }
        }

        ksort($keys);

        return ['queues' => array_keys($queues), 'routingKeys' => array_keys($keys)];
    }
}
