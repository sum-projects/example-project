<?php declare(strict_types=1);

namespace App\Tests\Integration\Customers\Infrastructure;

use App\Customers\Infrastructure\Persistence\CustomerUniqueIndexFailures;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class CustomerUniqueIndexesTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    public function test_the_registered_names_are_exactly_the_unique_indexes_of_the_customer_table(): void
    {
        $registered = array_keys(new CustomerUniqueIndexFailures()->failures());
        sort($registered);

        self::assertNotSame([], $this->uniqueIndexes());
        self::assertSame($this->uniqueIndexes(), $registered);
    }

    public function test_every_index_of_the_customer_table_starts_with_the_name_of_the_table(): void
    {
        /** @var list<string> $indexes */
        $indexes = $this->connection()->fetchFirstColumn(<<<'SQL'
            SELECT index_.relname
            FROM pg_index definition
            JOIN pg_class index_ ON index_.oid = definition.indexrelid
            JOIN pg_class table_ ON table_.oid = definition.indrelid
            JOIN pg_namespace schema_ ON schema_.oid = table_.relnamespace
            WHERE schema_.nspname = 'customers' AND table_.relname = 'customer'
            SQL);

        self::assertNotSame([], $indexes);
        foreach ($indexes as $index) {
            self::assertStringStartsWith('customer_', $index);
        }
    }

    public function test_a_second_customer_with_the_same_identifier_clashes_on_the_primary_key(): void
    {
        $this->insert(CustomerMother::ID);

        try {
            $this->insert(CustomerMother::ID);
            self::fail('The primary key should have refused the second customer.');
        } catch (UniqueConstraintViolationException $violation) {
            self::assertStringContainsString('"customer_pkey"', $violation->getMessage());
        }
    }

    public function test_the_primary_key_names_the_failure_that_the_domain_throws(): void
    {
        $failure = new CustomerUniqueIndexFailures()->failures()['customer_pkey']();

        self::assertSame('customer-already-registered', $failure->failureCode);
    }

    /**
     * @return list<string>
     */
    private function uniqueIndexes(): array
    {
        /** @var list<string> $indexes */
        $indexes = $this->connection()->fetchFirstColumn(<<<'SQL'
            SELECT index_.relname
            FROM pg_index definition
            JOIN pg_class index_ ON index_.oid = definition.indexrelid
            JOIN pg_class table_ ON table_.oid = definition.indrelid
            JOIN pg_namespace schema_ ON schema_.oid = table_.relnamespace
            WHERE schema_.nspname = 'customers' AND table_.relname = 'customer' AND definition.indisunique
            ORDER BY 1
            SQL);

        return $indexes;
    }

    private function insert(string $id): void
    {
        $this->connection()->executeStatement('SAVEPOINT before_insert');
        try {
            $this->connection()->executeStatement(
                'INSERT INTO customers.customer (id, first_name, last_name, email, status, lead_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, now(), now())',
                [$id, 'Ada', 'Nowak', CustomerMother::EMAIL, 'active', CustomerMother::LEAD_ID],
            );
        } catch (UniqueConstraintViolationException $violation) {
            $this->connection()->executeStatement('ROLLBACK TO SAVEPOINT before_insert');

            throw $violation;
        }
    }
}
