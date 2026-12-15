<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\Command;

use App\Sales\Application\Command\ChangeDealValueHandler;
use App\Sales\Contracts\Command\ChangeDealValue;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Event\DealValueChanged;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealCurrencyMismatch;
use App\Sales\Domain\Failure\DealNotFound;
use App\Sales\Domain\Failure\DealValueNotPositive;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\UnknownCurrency;
use App\Shared\Domain\Money;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\InMemoryDealRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChangeDealValueHandlerTest extends TestCase
{
    private const string NOW = '2026-11-20T09:30:00Z';

    private const string OTHER_ID = '0193a1b2-0000-7000-8000-0000000000d2';

    public function test_the_value_is_changed_and_saved(): void
    {
        $deals = new InMemoryDealRepository(DealMother::inNegotiation(), DealMother::inNegotiation(self::OTHER_ID));

        self::handle($deals, new ChangeDealValue(DealMother::ID, 275000, 'EUR'));

        $deal = $deals->get(DealId::fromString(DealMother::ID));
        self::assertEquals(new Money(275000, Currency::EUR), $deal->value);
        self::assertSame(DealStage::Negotiation, $deal->stage);
        self::assertEquals(new DateTimeImmutable(self::NOW), $deal->updatedAt);
        self::assertEquals(
            [new DealValueChanged($deal->id, new Money(275000, Currency::EUR), new DateTimeImmutable(self::NOW))],
            $deal->releaseEvents(),
        );
        self::assertEquals(DealMother::inNegotiation(self::OTHER_ID), $deals->get(DealId::fromString(self::OTHER_ID)));
    }

    public function test_the_value_the_deal_already_has_changes_nothing(): void
    {
        $deal = DealMother::inProposal();
        $deals = new InMemoryDealRepository($deal);

        self::handle($deals, new ChangeDealValue(DealMother::ID, DealMother::VALUE_AMOUNT, 'EUR'));

        self::assertEquals([$deal], $deals->all());
        self::assertSame([], $deals->get(DealId::fromString(DealMother::ID))->releaseEvents());
    }

    /**
     * @return iterable<string, array{DealStage, ChangeDealValue, class-string<Failure>}>
     */
    public static function refusedChanges(): iterable
    {
        yield 'a currency nobody pays with' => [DealStage::Won, new ChangeDealValue(DealMother::ID, 100, 'XXX'), UnknownCurrency::class];
        yield 'a closed deal' => [DealStage::Lost, new ChangeDealValue(DealMother::ID, 0, 'PLN'), DealAlreadyClosed::class];
        yield 'a value of zero' => [DealStage::Discovery, new ChangeDealValue(DealMother::ID, 0, 'PLN'), DealValueNotPositive::class];
        yield 'another currency' => [DealStage::Discovery, new ChangeDealValue(DealMother::ID, 100, 'PLN'), DealCurrencyMismatch::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('refusedChanges')]
    public function test_a_refused_deal_stays_as_it_was(DealStage $stage, ChangeDealValue $command, string $type): void
    {
        $deal = DealMother::inStage($stage);
        $deals = new InMemoryDealRepository($deal);

        try {
            self::handle($deals, $command);
        } catch (Failure $failure) {
            self::assertInstanceOf($type, $failure);
            self::assertEquals([$deal], $deals->all());

            return;
        }

        self::fail('The value was changed.');
    }

    public function test_an_unknown_deal_is_reported_before_a_malformed_value(): void
    {
        $this->expectException(DealNotFound::class);

        self::handle(new InMemoryDealRepository(), new ChangeDealValue(DealMother::ID, 0, 'XXX'));
    }

    private static function handle(InMemoryDealRepository $deals, ChangeDealValue $command): void
    {
        new ChangeDealValueHandler($deals, new FixedClock(self::NOW))($command);
    }
}
