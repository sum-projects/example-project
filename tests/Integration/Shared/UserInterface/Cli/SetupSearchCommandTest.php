<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\UserInterface\Cli;

use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\TheDealsIndex;
use App\Tests\Support\SharedKernelTestCase;

final class SetupSearchCommandTest extends SharedKernelTestCase
{
    use TheDealsIndex;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function test_the_command_sets_up_every_index_a_module_declares_and_reports_each_by_name(): void
    {
        $tester = $this->console('shared:search:setup');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('tests_notes: created, filled with 3 documents', $tester->getDisplay());
        self::assertStringContainsString(DealsIndex::ALIAS.':', $tester->getDisplay());
    }

    public function test_running_the_command_again_reports_the_indexes_as_up_to_date(): void
    {
        $this->console('shared:search:setup');

        $display = $this->console('shared:search:setup')->getDisplay();

        self::assertStringContainsString('tests_notes: up to date', $display);
        self::assertStringContainsString(DealsIndex::ALIAS.': up to date', $display);
    }

    public function test_an_outdated_index_is_reported_with_a_warning_and_the_command_still_succeeds(): void
    {
        $tester = $this->console('shared:search:setup');

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('tests_outdated_notes: outdated', $tester->getDisplay());
        self::assertStringContainsString('older mapping than the code', $tester->getDisplay());
    }

    public function test_the_command_creates_the_alias_of_the_deals_when_it_is_missing(): void
    {
        $this->recreateTheDealsIndex();
        $this->elasticsearch()->indices()->delete(['index' => DealsIndex::ALIAS.'_v1']);

        $display = $this->console('shared:search:setup')->getDisplay();

        self::assertStringContainsString(DealsIndex::ALIAS.': created', $display);
        self::assertTrue(self::confirmed($this->elasticsearch()->indices()->existsAlias(['name' => DealsIndex::ALIAS])));
    }
}
