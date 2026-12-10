<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\OverridesEnvironment;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Telemetry\RecordedSpans;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OpenTelemetry\API\Trace\StatusCode;

/**
 * A command that fails on a unique key: the message of the database exception holds the value of
 * the key, and no span of the trace may.
 */
final class SpansOfAFailingCommandTest extends SharedKernelTestCase
{
    use OverridesEnvironment;
    use RollsBackTransaction;

    protected function setUp(): void
    {
        $this->overrideEnvironment('OTEL_SDK_DISABLED', 'false');
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    public function test_no_span_of_the_trace_carries_the_data_of_the_failure(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'first'));

        try {
            $this->commands()->dispatch(new WriteNote($id, 'second'));
            self::fail('The second note should have been refused.');
        } catch (UniqueConstraintViolationException) {
            // Expected: its message holds the id.
        }

        $spans = $this->spans()->all();
        self::assertNotSame([], $spans);
        foreach ($spans as $span) {
            $everything = RecordedSpans::everythingIn($span);
            self::assertStringNotContainsString($id, $everything, $span->getName());
            self::assertStringNotContainsString('duplicate key', $everything, $span->getName());
        }
    }

    public function test_the_span_of_the_command_names_the_class_of_the_failure_and_is_an_error(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'first'));

        try {
            $this->commands()->dispatch(new WriteNote($id, 'second'));
        } catch (UniqueConstraintViolationException) {
            // Expected.
        }

        $commands = array_values(array_filter($this->spans()->all(), static fn ($span): bool => 'command WriteNote' === $span->getName()));
        self::assertCount(2, $commands);
        $failed = $commands[1];
        self::assertSame(StatusCode::STATUS_ERROR, $failed->getStatus()->getCode());
        self::assertSame(UniqueConstraintViolationException::class, $failed->getEvents()[0]->getAttributes()->get('exception.type'));
        self::assertSame('23505', $failed->getEvents()[0]->getAttributes()->get('db.response.status_code'));
    }

    private function spans(): RecordedSpans
    {
        $spans = $this->service(RecordedSpans::class);
        self::assertInstanceOf(RecordedSpans::class, $spans);

        return $spans;
    }
}
