<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

use App\Shared\Application\QueryHandler;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;

final readonly class ReportIsolationHandler implements QueryHandler
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(ReportIsolation $query): IsolationView
    {
        return new IsolationView(
            Sql::string($this->connection, 'SHOW transaction_isolation'),
            Sql::string($this->connection, 'SHOW transaction_read_only'),
        );
    }
}
