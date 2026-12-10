<?php declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;

/**
 * The tables of the fixture aggregate. They are created by the test, so that a test inside a
 * rolled-back transaction leaves nothing behind, and a test that commits drops them itself.
 */
final readonly class FixtureSchema
{
    public static function create(Connection $connection): void
    {
        $connection->executeStatement('CREATE TABLE tests_note (id VARCHAR(36) NOT NULL PRIMARY KEY, text VARCHAR(255) NOT NULL, acknowledged BOOLEAN NOT NULL DEFAULT FALSE, version INT NOT NULL DEFAULT 1)');
        $connection->executeStatement('CREATE TABLE tests_audit (id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY, entry TEXT NOT NULL)');
    }

    public static function drop(Connection $connection): void
    {
        $connection->executeStatement('DROP TABLE IF EXISTS tests_note');
        $connection->executeStatement('DROP TABLE IF EXISTS tests_audit');
    }

    /**
     * @return list<string> the entries of the audit, in the order they were written
     */
    public static function audit(Connection $connection): array
    {
        /** @var list<string> $entries */
        $entries = $connection->fetchFirstColumn('SELECT entry FROM tests_audit ORDER BY id');

        return $entries;
    }

    public static function noteCount(Connection $connection): int
    {
        return Sql::int($connection, 'SELECT COUNT(*) FROM tests_note');
    }
}
