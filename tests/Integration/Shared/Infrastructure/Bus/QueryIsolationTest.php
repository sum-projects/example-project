<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Query\IsolationView;
use App\Tests\Fixture\Query\ReportIsolation;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;

final class QueryIsolationTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function test_a_query_of_its_own_reads_one_snapshot_and_writes_nothing(): void
    {
        $view = $this->queries()->ask(new ReportIsolation(), IsolationView::class);

        self::assertSame('repeatable read', $view->isolationLevel);
        self::assertSame('on', $view->readOnly);
    }

    public function test_a_query_inside_a_transaction_keeps_its_isolation_and_still_writes_nothing(): void
    {
        $this->beginRollbackTransaction();

        $view = $this->queries()->ask(new ReportIsolation(), IsolationView::class);

        self::assertSame('read committed', $view->isolationLevel);
        self::assertSame('on', $view->readOnly);
    }

    public function test_the_connection_is_back_at_its_default_isolation_after_a_query(): void
    {
        $this->queries()->ask(new ReportIsolation(), IsolationView::class);

        self::assertSame('read committed', $this->connection()->fetchOne('SHOW transaction_isolation'));
        self::assertSame(0, $this->connection()->getTransactionNestingLevel());
    }
}
