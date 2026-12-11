<?php declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\After;

trait RollsBackTransaction
{
    protected function beginRollbackTransaction(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $connection->beginTransaction();
    }

    #[After]
    protected function rollBackTransaction(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
    }
}
