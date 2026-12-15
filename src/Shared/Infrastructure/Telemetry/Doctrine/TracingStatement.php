<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Doctrine;

use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Override;

final class TracingStatement extends AbstractStatementMiddleware
{
    public function __construct(
        Statement $wrappedStatement,
        private readonly StatementTracer $tracer,
        private readonly string $sql,
    ) {
        parent::__construct($wrappedStatement);
    }

    #[Override]
    public function execute(): Result
    {
        return $this->tracer->trace($this->sql, fn (): Result => parent::execute());
    }
}
