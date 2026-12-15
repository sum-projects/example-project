<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\Command;

use App\Sales\Application\Command\LoseDealHandler;
use App\Sales\Contracts\Command\LoseDeal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Event\DealLost;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealNotFound;
use App\Sales\Domain\Failure\InvalidLossReason;
use App\Sales\Domain\LossReason;
use App\Shared\Domain\Failure\Failure;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\InMemoryDealRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LoseDealHandlerTest extends TestCase
{
    private const string NOW = '2026-11-20T09:30:00Z';

    private const string OTHER_ID = '0193a1b2-0000-7000-8000-0000000000d2';

    public function test_the_deal_is_lost_with_the_trimmed_reason_and_saved(): void
    {
        $deals = new InMemoryDealRepository(DealMother::inProposal(), DealMother::inProposal(self::OTHER_ID));

        self::handle($deals, new LoseDeal(DealMother::ID, ' Chose a competitor. '));

        $deal = $deals->get(DealId::fromString(DealMother::ID));
        self::assertSame(DealStage::Lost, $deal->stage);
        self::assertSame('Chose a competitor.', $deal->lossReason?->value);
        self::assertEquals(new DateTimeImmutable(self::NOW), $deal->closedAt);
        self::assertEquals(
            [new DealLost($deal->id, new LossReason('Chose a competitor.'), new DateTimeImmutable(self::NOW))],
            $deal->releaseEvents(),
        );
        self::assertEquals(DealMother::inProposal(self::OTHER_ID), $deals->get(DealId::fromString(self::OTHER_ID)));
    }

    /**
     * @return iterable<string, array{DealStage, string, class-string<Failure>}>
     */
    public static function refusedLosses(): iterable
    {
        yield 'a won deal' => [DealStage::Won, 'Too late.', DealAlreadyClosed::class];
        yield 'a lost deal' => [DealStage::Lost, 'Too late.', DealAlreadyClosed::class];
        yield 'an empty reason' => [DealStage::Discovery, ' ', InvalidLossReason::class];
        yield 'an empty reason for a closed deal' => [DealStage::Won, '', InvalidLossReason::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('refusedLosses')]
    public function test_a_refused_deal_stays_as_it_was(DealStage $stage, string $reason, string $type): void
    {
        $deal = DealMother::inStage($stage);
        $deals = new InMemoryDealRepository($deal);

        try {
            self::handle($deals, new LoseDeal(DealMother::ID, $reason));
        } catch (Failure $failure) {
            self::assertInstanceOf($type, $failure);
            self::assertEquals([$deal], $deals->all());

            return;
        }

        self::fail('The deal was lost.');
    }

    public function test_an_unknown_deal_is_reported_before_a_malformed_reason(): void
    {
        $this->expectException(DealNotFound::class);

        self::handle(new InMemoryDealRepository(), new LoseDeal(DealMother::ID, ''));
    }

    private static function handle(InMemoryDealRepository $deals, LoseDeal $command): void
    {
        new LoseDealHandler($deals, new FixedClock(self::NOW))($command);
    }
}
