<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Shared\Infrastructure\Bus\TransactionLost;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Command\WriteNoteAfterAQueryLostTheConnection;
use App\Tests\Fixture\Command\WriteNoteAfterSwallowingALostTransaction;
use App\Tests\Fixture\Query\FindNoteAndLoseConnection;
use App\Tests\Fixture\Query\FindNoteThenFail;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\Logging\CapturedLogs;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Monolog\Level;

/**
 * The database drops the connection while a query runs: the transaction of the command it runs in
 * is gone, and nothing may be written around that.
 */
final class LostTransactionTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_query_whose_rollback_fails_inside_a_command_fails_the_command_with_transaction_lost(): void
    {
        $this->expectException(TransactionLost::class);
        $this->expectExceptionMessageIsOrContains('A query ended and its transaction could not be rolled back');

        $this->commands()->dispatch(new WriteNoteAfterAQueryLostTheConnection($this->uuid(), 'hello'));
    }

    public function test_nothing_of_that_command_is_stored(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAfterAQueryLostTheConnection($this->uuid(), 'hello'));
        } catch (TransactionLost) {
            // Expected.
        }

        $other = $this->otherConnection();
        self::assertSame(0, FixtureSchema::noteCount($other));
        self::assertSame(0, Sql::int($other, 'SELECT COUNT(*) FROM shared.outbox'));
        self::assertSame([], FixtureSchema::audit($other));
    }

    public function test_a_handler_that_catches_the_failure_and_goes_on_saving_an_aggregate_is_stopped_before_the_flush(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAfterSwallowingALostTransaction($this->uuid(), 'hello'));
            self::fail('The command should have been stopped.');
        } catch (TransactionLost $failure) {
            self::assertStringContainsString('The transaction of the command is gone', $failure->getMessage());
        }

        $other = $this->otherConnection();
        self::assertSame(0, FixtureSchema::noteCount($other));
        self::assertSame(0, Sql::int($other, 'SELECT COUNT(*) FROM shared.outbox'));
    }

    public function test_a_failed_rollback_after_a_failed_query_keeps_the_exception_of_the_query(): void
    {
        try {
            $this->queries()->ask(new FindNoteThenFail($this->uuid()), NoteView::class);
            self::fail('The query should have failed.');
        } catch (\Throwable $failure) {
            self::assertSame(\RuntimeException::class, $failure::class);
            self::assertSame('The query failed.', $failure->getMessage());
        }
        self::assertCount(1, $this->rollbackErrors());
    }

    public function test_a_failed_rollback_of_a_query_outside_any_command_is_logged_and_returns_the_result(): void
    {
        $view = $this->queries()->ask(new FindNoteAndLoseConnection($this->uuid()), NoteView::class);

        self::assertSame('seen', $view->text);
        self::assertCount(1, $this->rollbackErrors());
    }

    public function test_the_next_command_works_after_a_lost_transaction_in_a_command(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAfterAQueryLostTheConnection($this->uuid(), 'hello'));
        } catch (TransactionLost) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'after'));

        self::assertSame(1, FixtureSchema::noteCount($this->otherConnection()));
    }

    public function test_the_next_command_works_after_a_swallowed_lost_transaction(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAfterSwallowingALostTransaction($this->uuid(), 'hello'));
        } catch (TransactionLost) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'after'));

        self::assertSame(1, FixtureSchema::noteCount($this->otherConnection()));
    }

    public function test_the_next_command_works_after_a_failed_query_whose_rollback_failed(): void
    {
        try {
            $this->queries()->ask(new FindNoteThenFail($this->uuid()), NoteView::class);
        } catch (\RuntimeException) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'after'));

        self::assertSame(1, FixtureSchema::noteCount($this->otherConnection()));
    }

    public function test_the_next_command_works_after_a_query_outside_a_command_lost_its_rollback(): void
    {
        $this->queries()->ask(new FindNoteAndLoseConnection($this->uuid()), NoteView::class);

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'after'));

        self::assertSame(1, FixtureSchema::noteCount($this->otherConnection()));
    }

    /**
     * @return list<\Monolog\LogRecord>
     */
    private function rollbackErrors(): array
    {
        $logs = $this->service(CapturedLogs::class);
        self::assertInstanceOf(CapturedLogs::class, $logs);

        return array_values(array_filter(
            $logs->getRecords(),
            static fn ($record): bool => $record->level->value >= Level::Error->value && str_contains($record->message, 'rollback of a query'),
        ));
    }

    private function otherConnection(): Connection
    {
        $url = $_SERVER['DATABASE_URL'] ?? null;
        self::assertIsString($url);

        return DriverManager::getConnection([...new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url), 'dbname' => 'app_test']);
    }
}
