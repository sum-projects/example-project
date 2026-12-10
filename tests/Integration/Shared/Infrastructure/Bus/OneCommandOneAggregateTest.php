<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Shared\Application\Failure\ConcurrentModification;
use App\Shared\Infrastructure\Bus\MoreThanOneAggregateChanged;
use App\Shared\Infrastructure\Bus\NestedCommandDispatch;
use App\Tests\Fixture\Command\EditNote;
use App\Tests\Fixture\Command\EditNoteAfterAnotherWriter;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Command\WriteNoteFromHandler;
use App\Tests\Fixture\Command\WriteTwoNotes;
use App\Tests\Fixture\Domain\NoteEdited;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;

final class OneCommandOneAggregateTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    public function test_a_command_that_changes_two_aggregates_is_refused(): void
    {
        $this->expectException(MoreThanOneAggregateChanged::class);

        $this->commands()->dispatch(new WriteTwoNotes($this->uuid(), $this->uuid()));
    }

    public function test_a_command_that_changes_two_aggregates_commits_nothing(): void
    {
        try {
            $this->commands()->dispatch(new WriteTwoNotes($this->uuid(), $this->uuid()));
        } catch (MoreThanOneAggregateChanged) {
            // Expected.
        }

        self::assertSame(0, FixtureSchema::noteCount($this->connection()));
        self::assertSame([], FixtureSchema::audit($this->connection()));
        self::assertSame(0, Sql::int($this->connection(), 'SELECT COUNT(*) FROM shared.outbox'));
    }

    public function test_a_command_dispatched_inside_a_command_handler_is_refused(): void
    {
        $this->expectException(NestedCommandDispatch::class);

        $this->commands()->dispatch(new WriteNoteFromHandler($this->uuid(), 'hello'));
    }

    public function test_a_command_dispatched_inside_a_domain_event_handler_is_refused(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        $this->expectException(NestedCommandDispatch::class);

        $this->commands()->dispatch(new EditNote($id, NoteEdited::DISPATCH_FROM_HANDLER));
    }

    public function test_a_refused_nested_command_leaves_nothing_behind(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteFromHandler($this->uuid(), 'hello'));
        } catch (NestedCommandDispatch) {
            // Expected.
        }

        self::assertSame(0, FixtureSchema::noteCount($this->connection()));
    }

    public function test_another_command_runs_after_a_nested_command_was_refused(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteFromHandler($this->uuid(), 'hello'));
        } catch (NestedCommandDispatch) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }

    public function test_another_command_runs_after_a_command_of_two_aggregates_was_refused(): void
    {
        try {
            $this->commands()->dispatch(new WriteTwoNotes($this->uuid(), $this->uuid()));
        } catch (MoreThanOneAggregateChanged) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }

    public function test_a_lost_optimistic_lock_surfaces_as_a_concurrent_modification(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        $this->expectException(ConcurrentModification::class);

        $this->commands()->dispatch(new EditNoteAfterAnotherWriter($id, 'changed'));
    }

    public function test_a_lost_optimistic_lock_rolls_the_whole_command_back(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        try {
            $this->commands()->dispatch(new EditNoteAfterAnotherWriter($id, 'changed'));
        } catch (ConcurrentModification) {
            // Expected.
        }

        self::assertSame('hello', $this->connection()->fetchOne('SELECT text FROM tests_note WHERE id = ?', [$id]));
        self::assertSame(1, Sql::int($this->connection(), 'SELECT version FROM tests_note WHERE id = ?', [$id]));
    }
}
