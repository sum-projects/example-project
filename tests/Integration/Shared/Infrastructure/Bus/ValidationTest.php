<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Application\Failure\Violation;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;

final class ValidationTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    public function test_a_command_that_breaks_its_constraints_is_refused_with_every_violation_in_order(): void
    {
        try {
            $this->commands()->dispatch(new WriteNote('not-a-uuid', str_repeat('x', 21)));
            self::fail('The command should have been refused.');
        } catch (ValidationFailed $failure) {
            self::assertSame('validation-failed', $failure->failureCode);
            self::assertEquals([
                new Violation('id', 'This is not a valid UUID.'),
                new Violation('text', 'This value is too long. It should have 20 characters or less.'),
            ], $failure->violations);
        }
    }

    public function test_a_blank_value_is_a_violation_of_its_own_property(): void
    {
        try {
            $this->commands()->dispatch(new WriteNote($this->uuid(), ''));
            self::fail('The command should have been refused.');
        } catch (ValidationFailed $failure) {
            self::assertEquals([new Violation('text', 'This value should not be blank.')], $failure->violations);
        }
    }

    public function test_a_refused_command_reaches_no_handler_and_writes_nothing(): void
    {
        try {
            $this->commands()->dispatch(new WriteNote($this->uuid(), ''));
        } catch (ValidationFailed) {
            // Expected.
        }

        self::assertSame(0, FixtureSchema::noteCount($this->connection()));
        self::assertSame([], FixtureSchema::audit($this->connection()));
        self::assertSame(0, Sql::int($this->connection(), 'SELECT COUNT(*) FROM shared.outbox'));
    }

    public function test_a_refused_command_opens_no_transaction(): void
    {
        $level = $this->connection()->getTransactionNestingLevel();

        try {
            $this->commands()->dispatch(new WriteNote('not-a-uuid', 'hello'));
        } catch (ValidationFailed) {
            // Expected.
        }

        self::assertSame($level, $this->connection()->getTransactionNestingLevel());
    }

    public function test_a_query_that_breaks_its_constraints_is_refused_with_its_violations(): void
    {
        try {
            $this->queries()->ask(new FindNote('not-a-uuid'), NoteView::class);
            self::fail('The query should have been refused.');
        } catch (ValidationFailed $failure) {
            self::assertEquals([new Violation('id', 'This is not a valid UUID.')], $failure->violations);
        }
    }
}
