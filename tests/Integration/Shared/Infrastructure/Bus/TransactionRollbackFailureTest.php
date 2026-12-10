<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Command\WriteNoteAndLoseConnection;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\Logging\CapturedLogs;
use App\Tests\Support\MessagingTestCase;
use Monolog\Level;

/**
 * The database drops the connection under a command, which then fails: the transaction cannot be
 * rolled back, and the caller still has to learn what went wrong first.
 */
final class TransactionRollbackFailureTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_the_caller_gets_the_exception_of_the_handler_and_not_the_failure_of_the_rollback(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAndLoseConnection($this->uuid(), 'hello'));
            self::fail('The command should have failed.');
        } catch (\Throwable $failure) {
            self::assertSame(\RuntimeException::class, $failure::class);
            self::assertSame('The command failed after the connection was lost.', $failure->getMessage());
        }
    }

    public function test_the_failure_of_the_rollback_is_logged_with_its_cause(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAndLoseConnection($this->uuid(), 'hello'));
        } catch (\RuntimeException) {
            // Expected.
        }

        $errors = array_values(array_filter(
            $this->logs()->getRecords(),
            static fn ($record): bool => $record->level->value >= Level::Error->value && str_contains($record->message, 'rollback'),
        ));
        self::assertCount(1, $errors);
        self::assertInstanceOf(\Throwable::class, $errors[0]->context['exception'] ?? null);
    }

    public function test_the_next_command_works(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAndLoseConnection($this->uuid(), 'hello'));
        } catch (\RuntimeException) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'after'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }

    private function logs(): CapturedLogs
    {
        $logs = $this->service(CapturedLogs::class);
        self::assertInstanceOf(CapturedLogs::class, $logs);

        return $logs;
    }
}
