<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Shared\Infrastructure\Bus\UnexpectedQueryResult;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Command\WriteNoteAndReadItBack;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\FindNoteThatWrites;
use App\Tests\Fixture\Query\FindNoteWithWrongResult;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\DBAL\Exception as DbalException;

final class QueryBusTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    public function test_a_query_answers_with_the_result_object_of_its_handler(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        $view = $this->queries()->ask(new FindNote($id), NoteView::class);

        self::assertEquals(new NoteView($id, 'hello', false), $view);
    }

    public function test_a_handler_that_answers_with_another_class_is_refused(): void
    {
        $this->expectException(UnexpectedQueryResult::class);

        $this->queries()->ask(new FindNoteWithWrongResult($this->uuid()), NoteView::class);
    }

    public function test_a_query_handler_that_writes_fails_in_the_database(): void
    {
        $this->expectException(DbalException::class);

        $this->queries()->ask(new FindNoteThatWrites($this->uuid()), NoteView::class);
    }

    public function test_a_query_handler_that_writes_leaves_nothing_behind(): void
    {
        try {
            $this->queries()->ask(new FindNoteThatWrites($this->uuid()), NoteView::class);
        } catch (DbalException) {
            // Expected.
        }

        self::assertSame([], FixtureSchema::audit($this->connection()));
    }

    public function test_a_write_after_a_query_in_the_same_outer_transaction_succeeds(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        $this->queries()->ask(new FindNote($id), NoteView::class);

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'another'));

        self::assertSame(2, FixtureSchema::noteCount($this->connection()));
    }

    public function test_a_write_after_a_refused_query_in_the_same_outer_transaction_succeeds(): void
    {
        try {
            $this->queries()->ask(new FindNoteThatWrites($this->uuid()), NoteView::class);
        } catch (DbalException) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }

    public function test_a_query_inside_a_command_sees_what_the_command_wrote_and_has_not_committed(): void
    {
        $id = $this->uuid();

        $this->commands()->dispatch(new WriteNoteAndReadItBack($id, 'uncommitted'));

        self::assertContains('seen:uncommitted', FixtureSchema::audit($this->connection()));
    }

    public function test_a_query_leaves_the_transaction_it_found(): void
    {
        $level = $this->connection()->getTransactionNestingLevel();

        $this->queries()->ask(new FindNote($this->createNote()), NoteView::class);

        self::assertSame($level, $this->connection()->getTransactionNestingLevel());
    }

    private function createNote(): string
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        return $id;
    }
}
