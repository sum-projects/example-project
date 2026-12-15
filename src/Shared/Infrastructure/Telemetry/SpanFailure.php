<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry;

use Doctrine\DBAL\Driver\Exception as DriverException;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\SemConv\Attributes\DbAttributes;
use OpenTelemetry\SemConv\Attributes\ErrorAttributes;
use OpenTelemetry\SemConv\Attributes\ExceptionAttributes;
use PDOException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Throwable;

final readonly class SpanFailure
{
    public static function record(SpanInterface $span, Throwable $failure, bool $markFailed = true): void
    {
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

    private static function sqlState(Throwable $failure): ?string
    {
        for ($current = $failure; null !== $current; $current = $current->getPrevious()) {
            if ($current instanceof DriverException && null !== $current->getSQLState()) {
                return $current->getSQLState();
            }

            if ($current instanceof PDOException && \is_array($current->errorInfo) && \is_string($current->errorInfo[0] ?? null)) {
                return $current->errorInfo[0];
            }
        }

        return null;
    }
}
