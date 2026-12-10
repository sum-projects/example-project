<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\Database\BeginFailureSwitch;
use App\Tests\Support\Database\RefusedBegin;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\MessagingTestCase;

/**
 * BEGIN fails with an error that DBAL does not take for a lost connection. DBAL has raised its
 * nesting level by then, and a worker that goes on with a connection that believes it is inside a
 * transaction fails every command after this one.
 */
final class FailedBeginTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_command_whose_begin_fails_gives_the_caller_that_failure(): void
    {
        $this->theNextBeginFails();

        try {
            $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
            self::fail('The command should have failed.');
        } catch (\Throwable $failure) {
            self::assertTrue($this->hasInChain($failure), 'The refused BEGIN is not in the chain of the exception: '.$failure::class);
        }
    }

    public function test_the_next_command_works_after_one_whose_begin_failed(): void
    {
        $this->theNextBeginFails();
        try {
            $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        } catch (\Throwable) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'after'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
        self::assertSame(0, $this->connection()->getTransactionNestingLevel());
    }

    public function test_a_query_whose_begin_fails_gives_the_caller_that_failure(): void
    {
        $this->theNextBeginFails();

        try {
            $this->queries()->ask(new FindNote($this->uuid()), NoteView::class);
            self::fail('The query should have failed.');
        } catch (\Throwable $failure) {
            self::assertTrue($this->hasInChain($failure), 'The refused BEGIN is not in the chain of the exception: '.$failure::class);
        }
    }

    public function test_the_next_query_works_after_one_whose_begin_failed(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        $this->theNextBeginFails();
        try {
            $this->queries()->ask(new FindNote($id), NoteView::class);
        } catch (\Throwable) {
            // Expected.
        }

        $view = $this->queries()->ask(new FindNote($id), NoteView::class);

        self::assertSame('hello', $view->text);
        self::assertSame(0, $this->connection()->getTransactionNestingLevel());
    }

    private function theNextBeginFails(): void
    {
        $switch = $this->service(BeginFailureSwitch::class);
        self::assertInstanceOf(BeginFailureSwitch::class, $switch);
        $switch->failures = 1;
    }

    private function hasInChain(\Throwable $failure): bool
    {
        for ($current = $failure; null !== $current; $current = $current->getPrevious()) {
            if ($current instanceof RefusedBegin) {
                return true;
            }
        }

        return false;
    }
}
