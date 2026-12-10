<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Command\DiscardNote;
use App\Tests\Fixture\Command\EditNote;
use App\Tests\Fixture\Command\WriteAndEditNote;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Domain\NoteWithoutHandler;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;

final class DomainEventsTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    public function test_the_events_of_the_aggregate_are_published_in_the_order_they_were_recorded(): void
    {
        $this->commands()->dispatch(new WriteAndEditNote($this->uuid(), 'first text', 'second text'));

        $audit = FixtureSchema::audit($this->connection());
        self::assertCount(2, $audit);
        self::assertStringStartsWith('written:first text:', $audit[0]);
        self::assertSame('edited:second text', $audit[1]);
    }

    public function test_the_events_are_published_after_the_aggregate_was_written(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertStringContainsString(':exists=1:', FixtureSchema::audit($this->connection())[0]);
    }

    public function test_the_events_are_published_inside_the_transaction_of_the_command(): void
    {
        $outer = $this->connection()->getTransactionNestingLevel();

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertStringEndsWith(':level='.($outer + 1), FixtureSchema::audit($this->connection())[0]);
    }

    public function test_the_events_of_an_aggregate_are_published_only_once(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        // A second command that changes nothing must not publish the first one again.
        $this->commands()->dispatch(new EditNote($id, 'hello'));

        self::assertCount(1, FixtureSchema::audit($this->connection()));
    }

    public function test_a_command_that_changes_nothing_publishes_nothing(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        $this->connection()->executeStatement('DELETE FROM tests_audit');

        $this->commands()->dispatch(new EditNote($id, 'hello'));

        self::assertSame([], FixtureSchema::audit($this->connection()));
    }

    public function test_the_events_of_a_removed_aggregate_are_still_published(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        $this->connection()->executeStatement('DELETE FROM tests_audit');

        $this->commands()->dispatch(new DiscardNote($id));

        self::assertSame(['discarded:'.$id], FixtureSchema::audit($this->connection()));
        self::assertSame(0, FixtureSchema::noteCount($this->connection()));
    }

    public function test_the_changes_of_a_later_command_are_published_by_that_command_only(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        $this->commands()->dispatch(new EditNote($id, 'changed'));

        $audit = FixtureSchema::audit($this->connection());
        self::assertCount(2, $audit);
        self::assertSame('edited:changed', $audit[1]);
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function test_a_domain_event_without_a_handler_is_not_an_error(): void
    {
        $this->events()->publish(new NoteWithoutHandler(new \DateTimeImmutable('2026-01-01')));
    }
}
