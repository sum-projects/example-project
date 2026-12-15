<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Doctrine;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Override;

final class TracingConnection extends AbstractConnectionMiddleware
{
    public function __construct(Connection $wrappedConnection, private readonly StatementTracer $tracer)
    {
        parent::__construct($wrappedConnection);
    }

    #[Override]
    public function prepare(string $sql): Statement
    {
        return new TracingStatement(parent::prepare($sql), $this->tracer, $sql);
    }

    #[Override]
    public function query(string $sql): Result
    {
        return $this->tracer->trace($sql, fn (): Result => parent::query($sql));
    }

    #[Override]
    public function exec(string $sql): int|string
    {
        return $this->tracer->trace($sql, fn (): int|string => parent::exec($sql));
    }
}
