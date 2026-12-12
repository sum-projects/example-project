<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Infrastructure\Persistence\DealUniqueIndexFailures;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class DealUniqueIndexesTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    public function test_the_registered_names_are_exactly_the_unique_indexes_of_the_deal_table(): void
    {
        $registered = array_keys(new DealUniqueIndexFailures()->failures());
        sort($registered);

        self::assertNotSame([], $this->uniqueIndexes());
        self::assertSame($this->uniqueIndexes(), $registered);
    }

    public function test_every_index_of_the_deal_table_starts_with_the_name_of_the_table(): void
    {
        /** @var list<string> $indexes */
        $indexes = $this->connection()->fetchFirstColumn(<<<'SQL'
            SELECT index_.relname
            FROM pg_index definition
            JOIN pg_class index_ ON index_.oid = definition.indexrelid
            JOIN pg_class table_ ON table_.oid = definition.indrelid
            JOIN pg_namespace schema_ ON schema_.oid = table_.relnamespace
            WHERE schema_.nspname = 'sales' AND table_.relname = 'deal'
            SQL);

        self::assertNotSame([], $indexes);
        foreach ($indexes as $index) {
            self::assertStringStartsWith('deal_', $index);
        }
    }

    public function test_a_second_deal_with_the_same_identifier_clashes_on_the_primary_key(): void
    {
        $this->insert(DealMother::ID);

        try {
            $this->insert(DealMother::ID);
            self::fail('The primary key should have refused the second deal.');
        } catch (UniqueConstraintViolationException $violation) {
            self::assertStringContainsString('"deal_pkey"', $violation->getMessage());
        }
    }

    public function test_the_primary_key_names_the_failure_that_the_domain_throws(): void
    {
        $failure = new DealUniqueIndexFailures()->failures()['deal_pkey']();

        self::assertSame('deal-already-opened', $failure->failureCode);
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
            WHERE schema_.nspname = 'sales' AND table_.relname = 'deal' AND definition.indisunique
            ORDER BY 1
            SQL);

        return $indexes;
    }

    private function insert(string $id): void
    {
        $this->connection()->executeStatement('SAVEPOINT before_insert');
        try {
            $this->connection()->executeStatement(
                'INSERT INTO sales.deal (id, customer_id, lead_id, title, value, stage, owner_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, now(), now())',
                [$id, DealMother::CUSTOMER_ID, DealMother::LEAD_ID, DealMother::TITLE, '{"amount": 150000, "currency": "EUR"}', 'discovery', DealMother::OWNER_ID],
            );
        } catch (UniqueConstraintViolationException $violation) {
            $this->connection()->executeStatement('ROLLBACK TO SAVEPOINT before_insert');

            throw $violation;
        }
    }
}
