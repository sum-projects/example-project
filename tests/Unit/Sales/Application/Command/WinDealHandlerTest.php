<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\Command;

use App\Sales\Application\Command\WinDealHandler;
use App\Sales\Contracts\Command\WinDeal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Event\DealWon;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealNotFound;
use App\Sales\Domain\Failure\DealNotInNegotiation;
use App\Shared\Domain\Failure\Failure;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\InMemoryDealRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WinDealHandlerTest extends TestCase
{
    private const string NOW = '2026-11-20T09:30:00Z';

    private const string OTHER_ID = '0193a1b2-0000-7000-8000-0000000000d2';

    public function test_the_deal_is_won_and_saved(): void
    {
        $deals = new InMemoryDealRepository(DealMother::inNegotiation(), DealMother::inNegotiation(self::OTHER_ID));

        self::handle($deals, new WinDeal(DealMother::ID));

        $deal = $deals->get(DealId::fromString(DealMother::ID));
        self::assertSame(DealStage::Won, $deal->stage);
        self::assertEquals(new DateTimeImmutable(self::NOW), $deal->closedAt);
        self::assertEquals([new DealWon($deal->id, new DateTimeImmutable(self::NOW))], $deal->releaseEvents());
        self::assertEquals(DealMother::inNegotiation(self::OTHER_ID), $deals->get(DealId::fromString(self::OTHER_ID)));
    }

    /**
     * @return iterable<string, array{DealStage, class-string<Failure>}>
     */
    public static function refusedStages(): iterable
    {
        yield 'discovery' => [DealStage::Discovery, DealNotInNegotiation::class];
        yield 'proposal' => [DealStage::Proposal, DealNotInNegotiation::class];
        yield 'won' => [DealStage::Won, DealAlreadyClosed::class];
        yield 'lost' => [DealStage::Lost, DealAlreadyClosed::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('refusedStages')]
    public function test_a_refused_deal_stays_as_it_was(DealStage $stage, string $type): void
    {
        $deal = DealMother::inStage($stage);
        $deals = new InMemoryDealRepository($deal);

        try {
            self::handle($deals, new WinDeal(DealMother::ID));
        } catch (Failure $failure) {
            self::assertInstanceOf($type, $failure);
            self::assertEquals([$deal], $deals->all());

            return;
        }

        self::fail('The deal was won.');
    }

    public function test_an_unknown_deal_is_not_found(): void
    {
        $this->expectException(DealNotFound::class);

        self::handle(new InMemoryDealRepository(), new WinDeal(DealMother::ID));
    }

    private static function handle(InMemoryDealRepository $deals, WinDeal $command): void
    {
        new WinDealHandler($deals, new FixedClock(self::NOW))($command);
    }
}
