<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\UserInterface\Cli;

use App\Sales\Infrastructure\Search\DealIndexRebuildUnfinished;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\StoresDealsAndProjectsThem;
use App\Tests\Support\Sales\TheDealsIndex;
use App\Tests\Support\SharedKernelTestCase;

final class ReindexDealsCommandTest extends SharedKernelTestCase
{
    use RollsBackTransaction;
    use StoresDealsAndProjectsThem;
    use TheDealsIndex;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        $this->recreateTheDealsIndex();
    }

    public function test_the_command_brings_every_deal_of_the_table_into_the_index_and_reports_how_many(): void
    {
        $this->storeInPostgres(DealMother::inDiscovery('0193a1b2-0000-7000-8000-0000000000d1'));
        $this->storeInPostgres(DealMother::lost('0193a1b2-0000-7000-8000-0000000000d2'));

        $tester = $this->console('sales:deals:reindex');
        $this->refreshTheDealsIndex();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Indexed 2 deals.', $tester->getDisplay());
        self::assertSame(2, self::at(self::answer($this->elasticsearch()->count(['index' => DealsIndex::ALIAS])), 'count'));
    }

    public function test_the_command_refuses_to_start_over_an_unfinished_rebuild(): void
    {
        $this->elasticsearch()->indices()->create(['index' => DealsIndex::ALIAS.'_v1_20200101000000']);

        $this->expectException(DealIndexRebuildUnfinished::class);

        $this->console('sales:deals:reindex');
    }

    public function test_the_command_told_to_discard_the_unfinished_rebuild_deletes_it_and_completes(): void
    {
        $this->elasticsearch()->indices()->create(['index' => DealsIndex::ALIAS.'_v1_20200101000000']);

        $tester = $this->console('sales:deals:reindex', ['--discard-unfinished' => true]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFalse(self::confirmed($this->elasticsearch()->indices()->exists(['index' => DealsIndex::ALIAS.'_v1_20200101000000'])));
    }
}
