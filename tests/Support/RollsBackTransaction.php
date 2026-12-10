<?php declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\After;

/**
 * Wraps a test in a transaction of the application's own connection and rolls it back afterwards.
 * Whatever the code under test does inside is a savepoint of it. The test calls
 * beginRollbackTransaction() once the kernel is booted.
 */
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
