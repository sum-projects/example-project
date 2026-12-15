<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Doctrine;

use Doctrine\DBAL\Driver as DriverInterface;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Override;
use SensitiveParameter;

final class TracingDriver extends AbstractDriverMiddleware
{
    public function __construct(DriverInterface $wrappedDriver, private readonly StatementTracer $tracer)
    {
        parent::__construct($wrappedDriver);
    }

    #[Override]
    public function connect(#[SensitiveParameter] array $params): Connection
    {
        return new TracingConnection(parent::connect($params), $this->tracer);
    }
}
