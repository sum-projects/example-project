<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Shared\Domain\Failure\Failure;
use App\Shared\Infrastructure\Bus\UniqueIndexes;
use App\Tests\Fixture\Command\WriteAndEditNote;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Persistence\AuditEntryRepeated;
use App\Tests\Fixture\Persistence\NoteTextTaken;
use App\Tests\Fixture\Persistence\NoteUniqueIndexes;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * A unique index that a module registered stands for a failure of the domain (ADR 0020); every
 * other unique violation stays an unexpected error.
 */
final class UniqueIndexViolationTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
        $this->connection()->executeStatement('CREATE UNIQUE INDEX '.NoteUniqueIndexes::NOTE_TEXT.' ON tests_note (text)');
        $this->connection()->executeStatement('CREATE UNIQUE INDEX '.NoteUniqueIndexes::AUDIT_ENTRY.' ON tests_audit (entry)');
    }

    public function test_a_registered_unique_index_becomes_its_failure_when_a_command_violates_it(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'same text'));

        $failure = $this->failureOf(fn () => $this->commands()->dispatch(new WriteNote($this->uuid(), 'same text')));

        self::assertInstanceOf(NoteTextTaken::class, $failure);
        self::assertSame(NoteTextTaken::CODE, $failure->failureCode);
    }

    public function test_the_failure_of_a_unique_index_carries_no_database_error(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'private text'));

        $failure = $this->failureOf(fn () => $this->commands()->dispatch(new WriteNote($this->uuid(), 'private text')));

        self::assertNull($failure->getPrevious());
        self::assertStringNotContainsString('private text', $failure->getMessage());
    }

    public function test_a_command_that_violates_a_unique_index_leaves_nothing_behind_and_the_next_command_works(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'first'));
        $level = $this->connection()->getTransactionNestingLevel();

        $this->failureOf(fn () => $this->commands()->dispatch(new WriteNote($this->uuid(), 'first')));

        self::assertSame($level, $this->connection()->getTransactionNestingLevel());
        self::assertSame(1, FixtureSchema::noteCount($this->connection()));

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'second'));

        self::assertSame(2, FixtureSchema::noteCount($this->connection()));
    }

    public function test_a_violation_in_a_domain_event_handler_is_translated_and_the_command_is_rolled_back(): void
    {
        // The edited text is the text of the note, and the audit repeats it: only the audit may collide here.
        $this->connection()->executeStatement('DROP INDEX '.NoteUniqueIndexes::NOTE_TEXT);
        $this->commands()->dispatch(new WriteAndEditNote($this->uuid(), 'one', 'edited alike'));

        $failure = $this->failureOf(fn () => $this->commands()->dispatch(new WriteAndEditNote($this->uuid(), 'two', 'edited alike')));

        self::assertInstanceOf(AuditEntryRepeated::class, $failure);
        self::assertNull($failure->getPrevious());
        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
        self::assertCount(2, FixtureSchema::audit($this->connection()));
    }

    public function test_a_violation_of_an_index_nobody_registered_is_rethrown_as_it_is(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'first'));

        try {
            $this->commands()->dispatch(new WriteNote($id, 'second'));
            self::fail('The primary key should have been violated.');
        } catch (\Throwable $exception) {
            self::assertInstanceOf(UniqueConstraintViolationException::class, $exception);
        }

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }

    public function test_a_name_registered_twice_is_refused(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains(NoteUniqueIndexes::NOTE_TEXT);

        new UniqueIndexes([new NoteUniqueIndexes(), new NoteUniqueIndexes()]);
    }

    public function test_a_name_that_only_appears_in_the_detail_of_the_message_does_not_match(): void
    {
        $this->connection()->executeStatement('CREATE TABLE tests_other (code TEXT NOT NULL CONSTRAINT tests_other_code_key UNIQUE)');
        $value = '"'.NoteUniqueIndexes::NOTE_TEXT.'"';

        $violation = $this->violation(function () use ($value): void {
            $this->connection()->executeStatement('INSERT INTO tests_other (code) VALUES (?)', [$value]);
            $this->connection()->executeStatement('INSERT INTO tests_other (code) VALUES (?)', [$value]);
        });

        self::assertStringContainsString($value, $violation->getMessage());
        self::assertNull(new UniqueIndexes([new NoteUniqueIndexes()])->failureOf($violation));
    }

    public function test_the_name_of_the_index_in_the_first_line_of_the_message_matches(): void
    {
        $violation = $this->violation(function (): void {
            $this->connection()->executeStatement("INSERT INTO tests_audit (entry) VALUES ('x')");
            $this->connection()->executeStatement("INSERT INTO tests_audit (entry) VALUES ('x')");
        });

        self::assertInstanceOf(AuditEntryRepeated::class, new UniqueIndexes([new NoteUniqueIndexes()])->failureOf($violation));
    }

    public function test_a_violation_is_answered_with_a_new_failure_each_time(): void
    {
        $violation = $this->violation(function (): void {
            $this->connection()->executeStatement("INSERT INTO tests_audit (entry) VALUES ('x')");
            $this->connection()->executeStatement("INSERT INTO tests_audit (entry) VALUES ('x')");
        });
        $indexes = new UniqueIndexes([new NoteUniqueIndexes()]);

        self::assertNotSame($indexes->failureOf($violation), $indexes->failureOf($violation));
    }

    /**
     * @param \Closure(): void $violating
     */
    private function failureOf(\Closure $violating): Failure
    {
        try {
            $violating();
        } catch (Failure $failure) {
            return $failure;
        }

        self::fail('The command should have failed.');
    }

    /**
     * @param \Closure(): void $violating
     */
    private function violation(\Closure $violating): UniqueConstraintViolationException
    {
        $this->connection()->beginTransaction();
        try {
            $violating();
        } catch (UniqueConstraintViolationException $violation) {
            return $violation;
        } finally {
            $this->connection()->rollBack();
        }

        self::fail('The statements should have violated a unique index.');
    }
}
