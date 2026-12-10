<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Command\WriteAndEditNote;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Command\WriteNoteAndFail;
use App\Tests\Fixture\Domain\NoteEdited;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\After;

final class TransactionTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    private bool $committing = false;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    public function test_the_changes_of_a_command_are_written_when_it_succeeds(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }

    public function test_a_command_that_fails_after_saving_leaves_nothing_behind(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAndFail($this->uuid(), 'hello'));
        } catch (\RuntimeException) {
            // Expected.
        }

        self::assertSame(0, FixtureSchema::noteCount($this->connection()));
    }

    public function test_the_exception_of_the_handler_surfaces_and_not_the_wrapper_of_the_bus(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAndFail($this->uuid(), 'hello'));
            self::fail('The handler should have failed.');
        } catch (\Throwable $exception) {
            self::assertSame(\RuntimeException::class, $exception::class);
            self::assertSame('The handler failed after saving.', $exception->getMessage());
        }
    }

    public function test_a_domain_event_handler_that_fails_rolls_back_the_command_and_its_audit(): void
    {
        try {
            $this->commands()->dispatch(new WriteAndEditNote($this->uuid(), 'hello', NoteEdited::FAIL_IN_HANDLER));
            self::fail('The event handler should have failed.');
        } catch (\Throwable $exception) {
            self::assertSame(\RuntimeException::class, $exception::class);
            self::assertSame('A domain event handler failed.', $exception->getMessage());
        }

        self::assertSame(0, FixtureSchema::noteCount($this->connection()));
        self::assertSame([], FixtureSchema::audit($this->connection()));
    }

    public function test_the_transaction_of_a_failed_command_is_closed(): void
    {
        $level = $this->connection()->getTransactionNestingLevel();

        try {
            $this->commands()->dispatch(new WriteNoteAndFail($this->uuid(), 'hello'));
        } catch (\RuntimeException) {
            // Expected.
        }

        self::assertSame($level, $this->connection()->getTransactionNestingLevel());
    }

    public function test_the_unit_of_work_is_empty_after_a_successful_command(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame([], $this->identityMap());
    }

    public function test_the_unit_of_work_is_empty_after_a_failed_command(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAndFail($this->uuid(), 'hello'));
        } catch (\RuntimeException) {
            // Expected.
        }

        self::assertSame([], $this->identityMap());
    }

    public function test_the_next_command_works_after_one_failed_in_the_handler(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAndFail($this->uuid(), 'hello'));
        } catch (\RuntimeException) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'again'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }

    public function test_the_next_command_works_after_one_that_the_database_refused(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'first'));

        try {
            // The same primary key: the flush fails and closes the entity manager.
            $this->commands()->dispatch(new WriteNote($id, 'second'));
            self::fail('The database should have refused the second note.');
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'third'));

        self::assertSame(2, FixtureSchema::noteCount($this->connection()));
        self::assertTrue($this->entityManager()->isOpen());
    }

    public function test_a_command_that_succeeds_is_committed_for_every_other_connection(): void
    {
        $this->committing = true;
        $this->rollBackTransaction();
        FixtureSchema::drop($this->connection());
        FixtureSchema::create($this->connection());
        $id = $this->uuid();

        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        self::assertSame(1, FixtureSchema::noteCount($this->otherConnection()));
        self::assertSame(1, Sql::int($this->otherConnection(), 'SELECT COUNT(*) FROM shared.outbox'));
    }

    public function test_a_command_that_fails_is_committed_for_no_other_connection(): void
    {
        $this->committing = true;
        $this->rollBackTransaction();
        FixtureSchema::drop($this->connection());
        FixtureSchema::create($this->connection());

        try {
            $this->commands()->dispatch(new WriteNoteAndFail($this->uuid(), 'hello'));
        } catch (\RuntimeException) {
            // Expected.
        }

        self::assertSame(0, FixtureSchema::noteCount($this->otherConnection()));
    }

    #[After]
    protected function cleanUpWhatWasCommitted(): void
    {
        if (!$this->committing) {
            return;
        }

        $this->connection()->executeStatement('DELETE FROM shared.outbox');
        FixtureSchema::drop($this->connection());
    }

    /**
     * @return array<array<object>>
     */
    private function identityMap(): array
    {
        return array_values(array_filter($this->entityManager()->getUnitOfWork()->getIdentityMap()));
    }

    private function entityManager(): EntityManagerInterface
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }

    private function otherConnection(): Connection
    {
        $url = $_SERVER['DATABASE_URL'] ?? null;
        self::assertIsString($url);
        $params = new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url);

        return DriverManager::getConnection([...$params, 'dbname' => 'app_test']);
    }
}
