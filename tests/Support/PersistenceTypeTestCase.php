<?php declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * A DBAL type against a real column: the value is written as the type converts it, read back as
 * the database returns it, and converted again. The table lives in the test's transaction.
 */
abstract class PersistenceTypeTestCase extends SharedKernelTestCase
{
    use RollsBackTransaction;

    /**
     * The name the type is registered under.
     */
    abstract protected function typeName(): string;

    /**
     * The SQL type of the column that the test table gets.
     */
    abstract protected function columnType(): string;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        $this->connection()->executeStatement(\sprintf('CREATE TABLE tests_typed (id SERIAL PRIMARY KEY, value %s NULL)', $this->columnType()));
    }

    protected function type(): Type
    {
        return Type::getType($this->typeName());
    }

    protected function platform(): AbstractPlatform
    {
        return $this->connection()->getDatabasePlatform();
    }

    /**
     * Stores the value as the type converts it, and reads it back through the type.
     */
    protected function roundTrip(mixed $value): mixed
    {
        $raw = $this->type()->convertToDatabaseValue($value, $this->platform());
        self::assertTrue(null === $raw || \is_string($raw));
        $this->store($raw);

        return $this->type()->convertToPHPValue($this->stored(), $this->platform());
    }

    /**
     * Puts into the column what the database accepts, whatever the type would have written.
     */
    protected function store(?string $raw): void
    {
        $this->connection()->executeStatement('DELETE FROM tests_typed');
        $this->connection()->executeStatement('INSERT INTO tests_typed (value) VALUES (?)', [$raw]);
    }

    /**
     * What the database returns for the column.
     */
    protected function stored(): mixed
    {
        return $this->connection()->fetchOne('SELECT value FROM tests_typed');
    }

    /**
     * Reads the column through the type.
     */
    protected function read(): mixed
    {
        return $this->type()->convertToPHPValue($this->stored(), $this->platform());
    }
}
