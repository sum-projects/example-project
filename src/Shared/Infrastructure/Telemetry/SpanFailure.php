<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry;

use Doctrine\DBAL\Driver\Exception as DriverException;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\SemConv\Attributes\DbAttributes;
use OpenTelemetry\SemConv\Attributes\ErrorAttributes;
use OpenTelemetry\SemConv\Attributes\ExceptionAttributes;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/**
 * How every span records a failure: the class of the exception, and the SQLSTATE of a database
 * error, and nothing else. The message of an exception may carry data: PostgreSQL writes the
 * offending value into it ("Key (email)=(...) already exists"), and an HTTP client the address it
 * called. A trace is kept and shared more widely than a log, so the message and the stack trace,
 * whose arguments can carry the same, stay in the log, which carries the trace id of the span.
 */
final readonly class SpanFailure
{
    /**
     * @param bool $markFailed false when the exception is an outcome the span may still answer with a
     *                         success status for, such as a request that ends in a 404
     */
    public static function record(SpanInterface $span, \Throwable $failure, bool $markFailed = true): void
    {
        // The bus wraps what a handler threw; the handler's exception is the one that matters.
        if ($failure instanceof HandlerFailedException) {
            $failure = array_first($failure->getWrappedExceptions()) ?? $failure;
        }

        $attributes = [ExceptionAttributes::EXCEPTION_TYPE => $failure::class];
        if (null !== $sqlState = self::sqlState($failure)) {
            $attributes[DbAttributes::DB_RESPONSE_STATUS_CODE] = $sqlState;
        }

        $span->addEvent('exception', $attributes);
        if ($markFailed) {
            $span->setAttribute(ErrorAttributes::ERROR_TYPE, $failure::class);
            $span->setStatus(StatusCode::STATUS_ERROR);
        }
    }

    private static function sqlState(\Throwable $failure): ?string
    {
        for ($current = $failure; null !== $current; $current = $current->getPrevious()) {
            if ($current instanceof DriverException && null !== $current->getSQLState()) {
                return $current->getSQLState();
            }

            if ($current instanceof \PDOException && \is_array($current->errorInfo) && \is_string($current->errorInfo[0] ?? null)) {
                return $current->errorInfo[0];
            }
        }

        return null;
    }
}
