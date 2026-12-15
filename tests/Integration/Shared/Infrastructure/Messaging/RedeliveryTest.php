<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Sql;
use IteratorAggregate;
use ReflectionProperty;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\RejectRedeliveredMessageMiddleware;

final class RedeliveryTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_message_the_broker_redelivers_is_handled_once_by_the_next_consumer(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        $this->broker()->publish('tests.note_written.v1', json_encode(['id' => $id, 'text' => 'hello'], \JSON_THROW_ON_ERROR), ['type' => 'tests.note_written.v1']);
        $this->theBrokerRedeliversTheNextMessage();

        $this->consume('tests', 1, 20);

        self::assertTrue($this->queries()->ask(new FindNote($id), NoteView::class)->acknowledged);
        self::assertSame(['acknowledged:'.$id], $this->acknowledgements());
        self::assertSame([], $this->failedRows());
        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    public function test_a_message_the_broker_redelivers_and_nobody_can_decode_ends_as_one_row_in_the_failed_transport(): void
    {
        $this->broker()->publish('tests.note_written.v1', '{"id":"redelivered-marker"}', ['type' => 'tests.note_written.v1']);
        $this->theBrokerRedeliversTheNextMessage();

        $this->consume('tests', 1, 20);

        $rows = $this->failedRows();
        self::assertCount(1, $rows);
        self::assertStringContainsString('redelivered-marker', Sql::text($rows[0], 'body'));
        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    public function test_the_event_bus_leaves_out_only_the_middleware_that_rejects_a_redelivered_message(): void
    {
        $defaults = $this->messengerMiddlewareOf('tests.command_bus');
        self::assertContains(RejectRedeliveredMessageMiddleware::class, $defaults);

        self::assertSame(
            array_values(array_diff($defaults, [RejectRedeliveredMessageMiddleware::class])),
            $this->messengerMiddlewareOf('tests.event_bus'),
        );
    }

    /**
     * @return list<string>
     */
    private function acknowledgements(): array
    {
        return array_values(array_filter(
            FixtureSchema::audit($this->connection()),
            static fn (string $entry): bool => str_starts_with($entry, 'acknowledged:'),
        ));
    }

    private function theBrokerRedeliversTheNextMessage(): void
    {
        $broker = $this->broker();
        self::assertTrue($broker->takeWithoutAnswering(self::QUEUE), 'There is no message to take.');
        $broker->disconnect();
    }

    /**
     * @return list<string>
     */
    private function messengerMiddlewareOf(string $busId): array
    {
        $bus = $this->service($busId);
        $aggregate = new ReflectionProperty($bus, 'middlewareAggregate')->getValue($bus);
        self::assertInstanceOf(IteratorAggregate::class, $aggregate);

        $classes = [];
        foreach ($aggregate->getIterator() as $each) {
            if ($each instanceof MiddlewareInterface && !str_starts_with($each::class, 'App\\')) {
                $classes[] = $each::class;
            }
        }

        return $classes;
    }
}
