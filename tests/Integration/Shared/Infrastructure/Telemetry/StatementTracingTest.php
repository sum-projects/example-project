<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Telemetry;

use App\Shared\Infrastructure\Telemetry\Doctrine\TracingMiddleware;
use App\Tests\Support\Telemetry\RecordedSpans;
use App\Tests\Support\Telemetry\SpanRecorder;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\Exception as PdoException;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Tools\DsnParser;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class StatementTracingTest extends KernelTestCase
{
    private const string SECRET = 'a-value-that-must-never-be-exported';

    public function test_a_statement_under_an_active_span_gives_a_client_span_with_its_text(): void
    {
        $recorder = SpanRecorder::create();
        $connection = $this->tracedConnection($recorder);

        $recorder->inRootSpan('request', static fn (): mixed => $connection->executeQuery('SELECT 1 AS one'));

        $spans = $recorder->spansBelow('request');
        self::assertCount(1, $spans);
        self::assertSame('SELECT', $spans[0]->getName());
        self::assertSame(SpanKind::KIND_CLIENT, $spans[0]->getKind());
        self::assertSame('SELECT 1 AS one', $spans[0]->getAttributes()->get('db.query.text'));
        self::assertSame('postgresql', $spans[0]->getAttributes()->get('db.system.name'));
    }

    public function test_the_statement_span_is_a_child_of_the_active_span(): void
    {
        $recorder = SpanRecorder::create();
        $connection = $this->tracedConnection($recorder);

        $recorder->inRootSpan('request', static fn (): mixed => $connection->executeQuery('SELECT 1'));

        $root = $this->spanNamed($recorder, 'request');
        $statement = $recorder->spansBelow('request')[0];
        self::assertSame($root->getTraceId(), $statement->getTraceId());
        self::assertSame($root->getSpanId(), $statement->getParentSpanId());
    }

    public function test_a_bound_value_is_never_exported(): void
    {
        $recorder = SpanRecorder::create();
        $connection = $this->tracedConnection($recorder);

        $recorder->inRootSpan(
            'request',
            static fn (): mixed => $connection->executeQuery('SELECT ?::text AS secret', [self::SECRET]),
        );

        $statement = $recorder->spansBelow('request')[0];
        self::assertSame('SELECT ?::text AS secret', $statement->getAttributes()->get('db.query.text'));
        self::assertStringNotContainsString(self::SECRET, json_encode($statement->getAttributes()->toArray(), \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString(self::SECRET, $statement->getName());
    }

    public function test_a_statement_without_an_active_span_gives_no_span(): void
    {
        $recorder = SpanRecorder::create();
        $connection = $this->tracedConnection($recorder);

        $connection->executeQuery('SELECT 1');

        self::assertSame([], $recorder->spans());
    }

    public function test_a_failing_statement_gives_a_span_with_the_error_status(): void
    {
        $recorder = SpanRecorder::create();
        $connection = $this->tracedConnection($recorder);

        try {
            $recorder->inRootSpan('request', static fn (): mixed => $connection->executeQuery('SELECT * FROM table_that_does_not_exist'));
            self::fail('The statement should have failed.');
        } catch (DbalException) {
            // Expected.
        }

        $statement = $recorder->spansBelow('request')[0];
        self::assertSame(StatusCode::STATUS_ERROR, $statement->getStatus()->getCode());
        self::assertSame('exception', $statement->getEvents()[0]->getName());
    }

    public function test_a_failing_statement_gives_the_class_of_the_exception_and_the_sqlstate_and_nothing_of_the_data(): void
    {
        $recorder = SpanRecorder::create();
        $connection = $this->tracedConnection($recorder);
        $connection->executeStatement('CREATE TEMPORARY TABLE tests_unique (value TEXT PRIMARY KEY)');
        $connection->executeStatement('INSERT INTO tests_unique (value) VALUES (?)', [self::SECRET]);

        try {
            $recorder->inRootSpan('request', static fn (): mixed => $connection->executeStatement('INSERT INTO tests_unique (value) VALUES (?)', [self::SECRET]));
            self::fail('The second insert should have been refused.');
        } catch (UniqueConstraintViolationException) {
            // Expected: the message of this exception holds the value.
        }

        foreach ($recorder->spans() as $span) {
            $everything = RecordedSpans::everythingIn($span);
            self::assertStringNotContainsString(self::SECRET, $everything);
            self::assertStringNotContainsString('duplicate key', $everything);
            self::assertStringNotContainsString('already exists', $everything);
        }
        $statement = $recorder->spansBelow('request')[0];
        self::assertSame('23505', $statement->getEvents()[0]->getAttributes()->get('db.response.status_code'));
        self::assertSame(PdoException::class, $statement->getEvents()[0]->getAttributes()->get('exception.type'));
        self::assertSame(PdoException::class, $statement->getAttributes()->get('error.type'));
        self::assertSame('', $statement->getStatus()->getDescription());
    }

    private function tracedConnection(SpanRecorder $recorder): Connection
    {
        $url = $_SERVER['DATABASE_URL'] ?? null;
        self::assertIsString($url);
        $params = new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url);

        $configuration = new Configuration();
        $configuration->setMiddlewares([new TracingMiddleware($recorder->tracer())]);

        return DriverManager::getConnection([...$params, 'dbname' => 'app_test'], $configuration);
    }

    private function spanNamed(SpanRecorder $recorder, string $name): SpanDataInterface
    {
        foreach ($recorder->spans() as $span) {
            if ($span->getName() === $name) {
                return $span;
            }
        }

        self::fail(sprintf('No span named %s.', $name));
    }
}
