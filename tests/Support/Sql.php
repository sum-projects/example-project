<?php declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;

/**
 * Typed answers to the plain questions a test asks the database.
 */
final readonly class Sql
{
    /**
     * @param list<mixed> $parameters
     */
    public static function int(Connection $connection, string $sql, array $parameters = []): int
    {
        $value = $connection->fetchOne($sql, $parameters);

        return \is_numeric($value) ? (int) $value : throw new \LogicException(\sprintf('"%s" did not answer with a number.', $sql));
    }

    /**
     * @param list<mixed> $parameters
     */
    public static function string(Connection $connection, string $sql, array $parameters = []): string
    {
        $value = $connection->fetchOne($sql, $parameters);

        return \is_string($value) ? $value : throw new \LogicException(\sprintf('"%s" did not answer with a string.', $sql));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return \is_string($value) ? $value : throw new \LogicException(\sprintf('The column "%s" holds no string.', $column));
    }
}
