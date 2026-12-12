<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain;

use App\Sales\Domain\DealStage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DealStageTest extends TestCase
{
    /**
     * @return iterable<string, array{string, DealStage}>
     */
    public static function stages(): iterable
    {
        yield 'discovery' => ['discovery', DealStage::Discovery];
        yield 'proposal' => ['proposal', DealStage::Proposal];
        yield 'negotiation' => ['negotiation', DealStage::Negotiation];
        yield 'won' => ['won', DealStage::Won];
        yield 'lost' => ['lost', DealStage::Lost];
    }

    #[DataProvider('stages')]
    public function test_a_stage_is_stored_and_shown_as_its_lower_case_name(string $value, DealStage $stage): void
    {
        self::assertSame($stage, DealStage::from($value));
    }

    /**
     * @return iterable<string, array{DealStage, bool}>
     */
    public static function closedness(): iterable
    {
        yield 'discovery is open' => [DealStage::Discovery, false];
        yield 'proposal is open' => [DealStage::Proposal, false];
        yield 'negotiation is open' => [DealStage::Negotiation, false];
        yield 'won is closed' => [DealStage::Won, true];
        yield 'lost is closed' => [DealStage::Lost, true];
    }

    #[DataProvider('closedness')]
    public function test_won_and_lost_are_the_closed_stages(DealStage $stage, bool $closed): void
    {
        self::assertSame($closed, $stage->isClosed());
    }
}
