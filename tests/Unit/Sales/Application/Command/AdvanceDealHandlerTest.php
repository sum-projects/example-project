<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\Command;

use App\Sales\Application\Command\AdvanceDealHandler;
use App\Sales\Contracts\Command\AdvanceDeal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Event\DealAdvanced;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealAlreadyInNegotiation;
use App\Sales\Domain\Failure\DealNotFound;
use App\Shared\Domain\Failure\Failure;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\InMemoryDealRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AdvanceDealHandlerTest extends TestCase
{
    private const string NOW = '2026-11-20T09:30:00Z';

    private const string OTHER_ID = '0193a1b2-0000-7000-8000-0000000000d2';

    public function test_the_deal_is_advanced_and_saved(): void
    {
        $deals = new InMemoryDealRepository(DealMother::inDiscovery(), DealMother::inDiscovery(self::OTHER_ID));

        self::handle($deals, new AdvanceDeal(DealMother::ID));

        $deal = $deals->get(DealId::fromString(DealMother::ID));
        self::assertSame(DealStage::Proposal, $deal->stage);
        self::assertEquals(new DateTimeImmutable(self::NOW), $deal->updatedAt);
        self::assertEquals([new DealAdvanced($deal->id, DealStage::Proposal, new DateTimeImmutable(self::NOW))], $deal->releaseEvents());
        self::assertEquals(DealMother::inDiscovery(self::OTHER_ID), $deals->get(DealId::fromString(self::OTHER_ID)));
    }

    public function test_an_identifier_is_read_in_upper_case_too(): void
    {
        $deals = new InMemoryDealRepository(DealMother::inProposal());

        self::handle($deals, new AdvanceDeal(strtoupper(DealMother::ID)));

        self::assertSame(DealStage::Negotiation, $deals->get(DealId::fromString(DealMother::ID))->stage);
    }

    /**
     * @return iterable<string, array{DealStage, class-string<Failure>}>
     */
    public static function refusedStages(): iterable
    {
        yield 'negotiation' => [DealStage::Negotiation, DealAlreadyInNegotiation::class];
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
            self::handle($deals, new AdvanceDeal(DealMother::ID));
        } catch (Failure $failure) {
            self::assertInstanceOf($type, $failure);
            self::assertEquals([$deal], $deals->all());

            return;
        }

        self::fail('The deal was advanced.');
    }

    public function test_an_unknown_deal_is_not_found(): void
    {
        $this->expectException(DealNotFound::class);

        self::handle(new InMemoryDealRepository(), new AdvanceDeal(DealMother::ID));
    }

    private static function handle(InMemoryDealRepository $deals, AdvanceDeal $command): void
    {
        new AdvanceDealHandler($deals, new FixedClock(self::NOW))($command);
    }
}
