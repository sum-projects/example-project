<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Shared\Infrastructure\Bus\IntegrationEventOutsideTransaction;
use App\Shared\Infrastructure\Bus\UnknownEvent;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Fixture\Event\UnregisteredEvent;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;

/**
 * Without the rollback trait: the guard looks at the real transaction of the connection.
 */
final class EventBusTest extends SharedKernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        self::assertFalse($this->connection()->isTransactionActive(), 'This test must run outside a transaction.');
        $this->connection()->executeStatement('DELETE FROM shared.outbox');
    }

    public function test_an_integration_event_published_without_a_transaction_is_refused(): void
    {
        $this->expectException(IntegrationEventOutsideTransaction::class);

        $this->events()->publish(new NoteWrittenIntegrationEvent($this->uuid(), 'hello'));
    }

    public function test_an_integration_event_published_without_a_transaction_is_stored_nowhere(): void
    {
        try {
            $this->events()->publish(new NoteWrittenIntegrationEvent($this->uuid(), 'hello'));
        } catch (IntegrationEventOutsideTransaction) {
            // Expected.
        }

        self::assertSame(0, Sql::int($this->connection(), 'SELECT COUNT(*) FROM shared.outbox'));
    }

    public function test_an_object_that_is_neither_a_domain_event_nor_a_registered_integration_event_is_refused(): void
    {
        $this->expectException(UnknownEvent::class);

        $this->events()->publish(new UnregisteredEvent($this->uuid()));
    }

    public function test_an_unknown_event_is_refused_before_the_transaction_is_looked_at(): void
    {
        $this->connection()->beginTransaction();

        try {
            $this->events()->publish(new UnregisteredEvent($this->uuid()));
            self::fail('The event should have been refused.');
        } catch (UnknownEvent) {
            // Expected.
        } finally {
            $this->connection()->rollBack();
        }

        self::assertSame(0, Sql::int($this->connection(), 'SELECT COUNT(*) FROM shared.outbox'));
    }
}
