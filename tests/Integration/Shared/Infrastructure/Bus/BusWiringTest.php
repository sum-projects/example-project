<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Domain\NoteWritten;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use DateTimeImmutable;
use Symfony\Component\Messenger\Exception\NoHandlerForMessageException;
use Symfony\Component\Messenger\MessageBusInterface;

final class BusWiringTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    public function test_a_command_handler_is_reached_through_the_command_bus(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }

    public function test_a_query_handler_is_reached_through_the_query_bus(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        $view = $this->queries()->ask(new FindNote($id), NoteView::class);

        self::assertSame('hello', $view->text);
    }

    public function test_a_domain_event_handler_is_reached_through_the_event_bus(): void
    {
        $this->events()->publish(new NoteWritten($this->uuid(), 'hello', new DateTimeImmutable('2026-01-01')));

        self::assertCount(1, FixtureSchema::audit($this->connection()));
    }

    public function test_a_command_asked_on_the_query_bus_finds_no_handler(): void
    {
        $this->expectException(NoHandlerForMessageException::class);

        $this->queries()->ask(new WriteNote($this->uuid(), 'hello'), NoteView::class);
    }

    public function test_a_query_dispatched_on_the_command_bus_finds_no_handler(): void
    {
        $this->expectException(NoHandlerForMessageException::class);

        $this->commands()->dispatch(new FindNote($this->uuid()));
    }

    public function test_a_domain_event_dispatched_on_the_command_bus_finds_no_handler(): void
    {
        $this->expectException(NoHandlerForMessageException::class);

        $this->commands()->dispatch(new NoteWritten($this->uuid(), 'hello', new DateTimeImmutable('2026-01-01')));
    }

    public function test_a_command_dispatched_on_the_event_bus_of_the_workers_runs_no_handler(): void
    {
        $bus = $this->service('tests.event_bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame(0, FixtureSchema::noteCount($this->connection()));
    }
}
