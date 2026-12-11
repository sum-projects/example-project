<?php declare(strict_types=1);

namespace App\Tests\Integration\Leads\Infrastructure;

use App\Leads\Domain\LeadStatus;
use App\Leads\Infrastructure\Persistence\LeadUniqueIndexFailures;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The names that the module registers for ADR 0020 are the unique indexes that the database has,
 * and the one that guards the email covers the statuses that the domain says are open.
 */
final class LeadUniqueIndexesTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    public function test_the_registered_names_are_exactly_the_unique_indexes_of_the_lead_table_besides_its_primary_key(): void
    {
        /** @var list<string> $indexes */
        $indexes = $this->connection()->fetchFirstColumn(<<<'SQL'
            SELECT index_.relname
            FROM pg_index definition
            JOIN pg_class index_ ON index_.oid = definition.indexrelid
            JOIN pg_class table_ ON table_.oid = definition.indrelid
            JOIN pg_namespace schema_ ON schema_.oid = table_.relnamespace
            WHERE schema_.nspname = 'leads' AND table_.relname = 'lead' AND definition.indisunique AND NOT definition.indisprimary
            ORDER BY 1
            SQL);
        $registered = array_keys(new LeadUniqueIndexFailures()->failures());
        sort($registered);

        self::assertNotSame([], $indexes);
        self::assertSame($indexes, $registered);
    }

    public function test_every_registered_name_starts_with_the_name_of_its_table(): void
    {
        foreach (array_keys(new LeadUniqueIndexFailures()->failures()) as $name) {
            self::assertStringStartsWith('lead_', $name);
        }
    }

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideStatuses(): iterable
    {
        foreach (LeadStatus::cases() as $status) {
            yield $status->value => [$status];
        }
    }

    #[DataProvider('provideStatuses')]
    public function test_two_leads_of_one_address_in_the_same_status_clash_exactly_when_the_status_is_open(LeadStatus $status): void
    {
        $this->insert('0193a1b2-0000-7000-8000-000000000001', 'ada@example.com', $status);

        self::assertSame(!$status->isTerminal(), $this->clashes('0193a1b2-0000-7000-8000-000000000002', 'ada@example.com', $status));
    }

    #[DataProvider('provideStatuses')]
    public function test_a_lead_clashes_with_an_open_lead_of_its_address_exactly_when_it_is_open_itself(LeadStatus $status): void
    {
        $this->insert('0193a1b2-0000-7000-8000-000000000001', 'ada@example.com', LeadStatus::New);

        self::assertSame(!$status->isTerminal(), $this->clashes('0193a1b2-0000-7000-8000-000000000002', 'ada@example.com', $status));
    }

    #[DataProvider('provideStatuses')]
    public function test_a_lead_clashes_with_a_closed_lead_of_its_address_never(LeadStatus $status): void
    {
        $this->insert('0193a1b2-0000-7000-8000-000000000001', 'ada@example.com', LeadStatus::Converted);

        self::assertFalse($this->clashes('0193a1b2-0000-7000-8000-000000000002', 'ada@example.com', $status));
    }

    public function test_the_index_names_the_failure_that_the_domain_throws(): void
    {
        $failure = new LeadUniqueIndexFailures()->failures()['lead_active_email_uniq']();

        self::assertSame('lead-email-already-taken', $failure->failureCode);
    }

    private function insert(string $id, string $email, LeadStatus $status): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO leads.lead (id, first_name, last_name, email, source, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, now(), now())',
            [$id, 'Ada', 'Nowak', $email, 'website', $status->value],
        );
    }

    private function clashes(string $id, string $email, LeadStatus $status): bool
    {
        $this->connection()->beginTransaction();
        try {
            $this->insert($id, $email, $status);

            return false;
        } catch (UniqueConstraintViolationException $violation) {
            self::assertStringContainsString('"lead_active_email_uniq"', $violation->getMessage());

            return true;
        } finally {
            $this->connection()->rollBack();
        }
    }
}
