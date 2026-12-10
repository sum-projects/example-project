<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Doctrine;

use App\Shared\Infrastructure\Telemetry\ActiveSpan;
use App\Shared\Infrastructure\Telemetry\SpanFailure;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\SemConv\Attributes\DbAttributes;

final readonly class StatementTracer
{
    private const int MAX_STATEMENT_LENGTH = 2048;

    public function __construct(private TracerInterface $tracer)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function trace(string $sql, callable $operation): mixed
    {
        // Work outside a traced request or message, such as a migration or the health check,
        // would start a trace of one span each.
        if (null === ActiveSpan::context()) {
            return $operation();
        }

        $span = $this->tracer->spanBuilder($this->spanName($sql))
            ->setSpanKind(SpanKind::KIND_CLIENT)
            ->setAttribute(DbAttributes::DB_SYSTEM_NAME, DbAttributes::DB_SYSTEM_NAME_VALUE_POSTGRESQL)
            ->setAttribute(DbAttributes::DB_QUERY_TEXT, mb_substr($sql, 0, self::MAX_STATEMENT_LENGTH))
            ->startSpan();
        $scope = $span->activate();

        try {
            return $operation();
        } catch (\Throwable $exception) {
            SpanFailure::record($span, $exception);

            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /**
     * The keyword that starts the statement keeps the number of distinct names small.
     */
    /**
     * @return non-empty-string
     */
    private function spanName(string $sql): string
    {
        $keyword = strtok(ltrim($sql), " \t\r\n(");

        return false === $keyword ? 'DB' : strtoupper($keyword);
    }
}
