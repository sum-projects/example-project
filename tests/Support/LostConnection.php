<?php declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * What a restart of the database or a failure of the network does to a connection: the server drops it.
 */
final readonly class LostConnection
{
    public static function of(Connection $connection): void
    {
        $backend = Sql::int($connection, 'SELECT pg_backend_pid()');
        $url = $_SERVER['DATABASE_URL'] ?? null;
        \assert(\is_string($url));
        $other = DriverManager::getConnection([...new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url), 'dbname' => 'app_test']);
        $other->executeStatement('SELECT pg_terminate_backend(?)', [$backend]);
        $other->close();
    }
}
