<?php declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

abstract class PersistenceTypeTestCase extends SharedKernelTestCase
{
    use RollsBackTransaction;

    abstract protected function typeName(): string;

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

    protected function roundTrip(mixed $value): mixed
    {
        $raw = $this->type()->convertToDatabaseValue($value, $this->platform());
        self::assertTrue(null === $raw || \is_string($raw));
        $this->store($raw);

        return $this->type()->convertToPHPValue($this->stored(), $this->platform());
    }

    protected function store(?string $raw): void
    {
        $this->connection()->executeStatement('DELETE FROM tests_typed');
        $this->connection()->executeStatement('INSERT INTO tests_typed (value) VALUES (?)', [$raw]);
    }

    protected function stored(): mixed
    {
        return $this->connection()->fetchOne('SELECT value FROM tests_typed');
    }

    protected function read(): mixed
    {
        return $this->type()->convertToPHPValue($this->stored(), $this->platform());
    }
}
