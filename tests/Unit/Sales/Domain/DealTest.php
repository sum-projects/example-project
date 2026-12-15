<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain;

use App\Sales\Domain\CustomerId;
use App\Sales\Domain\Deal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\DealTitle;
use App\Sales\Domain\Event\DealAdvanced;
use App\Sales\Domain\Event\DealLost;
use App\Sales\Domain\Event\DealOpened;
use App\Sales\Domain\Event\DealValueChanged;
use App\Sales\Domain\Event\DealWon;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealAlreadyInNegotiation;
use App\Sales\Domain\Failure\DealCurrencyMismatch;
use App\Sales\Domain\Failure\DealNotInNegotiation;
use App\Sales\Domain\Failure\DealValueNotPositive;
use App\Sales\Domain\LeadId;
use App\Sales\Domain\LossReason;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Sales\DealBuilder;
use App\Tests\Support\Sales\DealMother;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DealTest extends TestCase
{
    private const string NOW = '2026-11-20T09:30:00Z';

    public function test_a_deal_opened_from_a_lead_starts_in_discovery(): void
    {
        $id = DealId::fromString(DealMother::ID);
        $customerId = CustomerId::fromString(DealMother::CUSTOMER_ID);
        $leadId = LeadId::fromString(DealMother::LEAD_ID);
        $title = new DealTitle(DealMother::TITLE);
        $value = new Money(150000, Currency::EUR);
        $ownerId = SalesRepId::fromString(DealMother::OWNER_ID);

        $deal = Deal::openFromLead($id, $customerId, $leadId, $title, $value, $ownerId, self::clock());

        self::assertSame($id, $deal->id);
        self::assertSame($customerId, $deal->customerId);
        self::assertSame($leadId, $deal->leadId);
        self::assertSame($title, $deal->title);
        self::assertSame($value, $deal->value);
        self::assertSame($ownerId, $deal->ownerId);
        self::assertSame(DealStage::Discovery, $deal->stage);
        self::assertNull($deal->lossReason);
        self::assertEquals(self::now(), $deal->createdAt);
        self::assertEquals(self::now(), $deal->updatedAt);
        self::assertNull($deal->closedAt);
        self::assertSame(1, $deal->version);
        self::assertEquals(
            [new DealOpened($id, $customerId, $leadId, $title, $value, $ownerId, self::now())],
            $deal->releaseEvents(),
        );
    }

    public function test_the_smallest_positive_value_opens_a_deal(): void
    {
        $deal = DealBuilder::aDeal()->withValue(1, Currency::PLN)->build();

        self::assertEquals(new Money(1, Currency::PLN), $deal->value);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function valuesNotPositive(): iterable
    {
        yield 'zero' => [0];
        yield 'one below zero' => [-1];
        yield 'far below zero' => [-150000];
    }

    #[DataProvider('valuesNotPositive')]
    public function test_a_deal_cannot_be_opened_with_a_value_of_zero_or_less(int $amount): void
    {
        try {
            Deal::openFromLead(
                DealId::fromString(DealMother::ID),
                CustomerId::fromString(DealMother::CUSTOMER_ID),
                LeadId::fromString(DealMother::LEAD_ID),
                new DealTitle(DealMother::TITLE),
                new Money($amount, Currency::EUR),
                SalesRepId::fromString(DealMother::OWNER_ID),
                self::clock(),
            );
        } catch (DealValueNotPositive $failure) {
            self::assertSame('deal-value-not-positive', $failure->failureCode);
            self::assertSame('The value of a deal must be greater than zero.', $failure->getMessage());

            return;
        }

        self::fail('The deal was opened.');
    }

    /**
     * @return iterable<string, array{DealStage, DealStage}>
     */
    public static function advances(): iterable
    {
        yield 'discovery to proposal' => [DealStage::Discovery, DealStage::Proposal];
        yield 'proposal to negotiation' => [DealStage::Proposal, DealStage::Negotiation];
    }

    #[DataProvider('advances')]
    public function test_advancing_moves_an_open_deal_exactly_one_stage_forward(DealStage $from, DealStage $to): void
    {
        $deal = DealMother::inStage($from);
        $createdAt = $deal->createdAt;

        $deal->advance(self::clock());

        self::assertSame($to, $deal->stage);
        self::assertEquals(self::now(), $deal->updatedAt);
        self::assertEquals($createdAt, $deal->createdAt);
        self::assertNull($deal->closedAt);
        self::assertEquals([new DealAdvanced($deal->id, $to, self::now())], $deal->releaseEvents());
    }

    public function test_a_deal_in_negotiation_cannot_be_advanced(): void
    {
        $failure = self::assertRefused(DealMother::inNegotiation(), static function (Deal $deal): void {
            $deal->advance(self::clock());
        });

        self::assertInstanceOf(DealAlreadyInNegotiation::class, $failure);
        self::assertSame('deal-already-in-negotiation', $failure->failureCode);
        self::assertSame('A deal in negotiation cannot be advanced; it is won or lost instead.', $failure->getMessage());
    }

    public function test_a_deal_in_negotiation_can_be_won(): void
    {
        $deal = DealMother::inNegotiation();

        $deal->win(self::clock());

        self::assertSame(DealStage::Won, $deal->stage);
        self::assertEquals(self::now(), $deal->closedAt);
        self::assertEquals(self::now(), $deal->updatedAt);
        self::assertEquals($deal->updatedAt, $deal->closedAt);
        self::assertEquals(new DateTimeImmutable(DealMother::OPENED_AT), $deal->createdAt);
        self::assertNull($deal->lossReason);
        self::assertEquals([new DealWon($deal->id, self::now())], $deal->releaseEvents());
    }

    /**
     * @return iterable<string, array{DealStage}>
     */
    public static function stagesBeforeNegotiation(): iterable
    {
        yield 'discovery' => [DealStage::Discovery];
        yield 'proposal' => [DealStage::Proposal];
    }

    #[DataProvider('stagesBeforeNegotiation')]
    public function test_only_a_deal_in_negotiation_can_be_won(DealStage $stage): void
    {
        $failure = self::assertRefused(DealMother::inStage($stage), static function (Deal $deal): void {
            $deal->win(self::clock());
        });

        self::assertInstanceOf(DealNotInNegotiation::class, $failure);
        self::assertSame('deal-not-in-negotiation', $failure->failureCode);
        self::assertSame(
            \sprintf('Only a deal in negotiation can be won; the deal is in stage "%s".', $stage->value),
            $failure->getMessage(),
        );
    }

    /**
     * @return iterable<string, array{DealStage}>
     */
    public static function openStages(): iterable
    {
        yield 'discovery' => [DealStage::Discovery];
        yield 'proposal' => [DealStage::Proposal];
        yield 'negotiation' => [DealStage::Negotiation];
    }

    #[DataProvider('openStages')]
    public function test_an_open_deal_can_be_lost_with_a_reason(DealStage $stage): void
    {
        $deal = DealMother::inStage($stage);
        $reason = new LossReason('The customer chose another supplier.');

        $deal->lose($reason, self::clock());

        self::assertSame(DealStage::Lost, $deal->stage);
        self::assertSame($reason, $deal->lossReason);
        self::assertEquals(self::now(), $deal->closedAt);
        self::assertEquals(self::now(), $deal->updatedAt);
        self::assertEquals($deal->updatedAt, $deal->closedAt);
        self::assertEquals([new DealLost($deal->id, $reason, self::now())], $deal->releaseEvents());
    }

    #[DataProvider('openStages')]
    public function test_the_value_of_an_open_deal_can_be_changed_without_changing_its_stage(DealStage $stage): void
    {
        $deal = DealMother::inStage($stage);
        $value = new Money(275000, Currency::EUR);

        $deal->changeValue($value, self::clock());

        self::assertSame($value, $deal->value);
        self::assertSame($stage, $deal->stage);
        self::assertEquals(self::now(), $deal->updatedAt);
        self::assertNull($deal->closedAt);
        self::assertEquals([new DealValueChanged($deal->id, $value, self::now())], $deal->releaseEvents());
    }

    public function test_the_value_can_be_lowered_to_the_smallest_positive_amount(): void
    {
        $deal = DealMother::inDiscovery();

        $deal->changeValue(new Money(1, Currency::EUR), self::clock());

        self::assertEquals(new Money(1, Currency::EUR), $deal->value);
    }

    #[DataProvider('openStages')]
    public function test_changing_the_value_to_the_value_the_deal_already_has_changes_nothing(DealStage $stage): void
    {
        $deal = DealMother::inStage($stage);
        $before = clone $deal;

        $deal->changeValue(new Money(DealMother::VALUE_AMOUNT, DealMother::VALUE_CURRENCY), self::clock());

        self::assertEquals($before, $deal);
        self::assertSame([], $deal->releaseEvents());
    }

    #[DataProvider('valuesNotPositive')]
    public function test_the_value_cannot_be_changed_to_zero_or_less(int $amount): void
    {
        $failure = self::assertRefused(DealMother::inProposal(), static function (Deal $deal) use ($amount): void {
            $deal->changeValue(new Money($amount, Currency::EUR), self::clock());
        });

        self::assertInstanceOf(DealValueNotPositive::class, $failure);
        self::assertSame('deal-value-not-positive', $failure->failureCode);
    }

    public function test_the_value_cannot_be_changed_to_another_currency(): void
    {
        $failure = self::assertRefused(DealMother::inProposal(), static function (Deal $deal): void {
            $deal->changeValue(new Money(DealMother::VALUE_AMOUNT, Currency::PLN), self::clock());
        });

        self::assertInstanceOf(DealCurrencyMismatch::class, $failure);
        self::assertSame('deal-currency-mismatch', $failure->failureCode);
        self::assertSame('The deal is in EUR; its value cannot be changed to a value in PLN.', $failure->getMessage());
    }

    /**
     * @return iterable<string, array{DealStage, string}>
     */
    public static function closedDealsAndOperations(): iterable
    {
        foreach ([DealStage::Won, DealStage::Lost] as $stage) {
            foreach (array_keys(self::operations()) as $operation) {
                yield \sprintf('%s, %s', $stage->value, $operation) => [$stage, $operation];
            }
        }
    }

    #[DataProvider('closedDealsAndOperations')]
    public function test_a_closed_deal_allows_no_operation(DealStage $stage, string $operation): void
    {
        $failure = self::assertRefused(DealMother::inStage($stage), self::operations()[$operation]);

        self::assertInstanceOf(DealAlreadyClosed::class, $failure);
        self::assertSame('deal-already-closed', $failure->failureCode);
        self::assertSame(
            \sprintf('A closed deal cannot be changed; the deal is in stage "%s".', $stage->value),
            $failure->getMessage(),
        );
    }

    /**
     * @return iterable<string, array{DealStage}>
     */
    public static function closedStages(): iterable
    {
        yield 'won' => [DealStage::Won];
        yield 'lost' => [DealStage::Lost];
    }

    #[DataProvider('closedStages')]
    public function test_a_closed_deal_refuses_even_the_value_it_already_has(DealStage $stage): void
    {
        $failure = self::assertRefused(DealMother::inStage($stage), static function (Deal $deal): void {
            $deal->changeValue(new Money(DealMother::VALUE_AMOUNT, DealMother::VALUE_CURRENCY), self::clock());
        });

        self::assertInstanceOf(DealAlreadyClosed::class, $failure);
    }

    /**
     * @return iterable<string, array{DealStage, Money, class-string<Failure>}>
     */
    public static function failuresInOrder(): iterable
    {
        yield 'a closed deal before a value of zero' => [DealStage::Won, new Money(0, Currency::EUR), DealAlreadyClosed::class];
        yield 'a closed deal before another currency' => [DealStage::Lost, new Money(100, Currency::PLN), DealAlreadyClosed::class];
        yield 'a value of zero before another currency' => [DealStage::Proposal, new Money(0, Currency::PLN), DealValueNotPositive::class];
        yield 'a value below zero before another currency' => [DealStage::Discovery, new Money(-1, Currency::USD), DealValueNotPositive::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('failuresInOrder')]
    public function test_the_first_broken_rule_is_reported_when_several_are_broken(DealStage $stage, Money $value, string $type): void
    {
        $failure = self::assertRefused(DealMother::inStage($stage), static function (Deal $deal) use ($value): void {
            $deal->changeValue($value, self::clock());
        });

        self::assertInstanceOf($type, $failure);
    }

    public function test_the_customer_the_lead_the_owner_and_the_title_stay_through_the_pipeline(): void
    {
        $deal = DealMother::inDiscovery();

        $deal->advance(self::clock());
        $deal->changeValue(new Money(99, Currency::EUR), self::clock());
        $deal->advance(self::clock());
        $deal->win(self::clock());

        self::assertEquals(CustomerId::fromString(DealMother::CUSTOMER_ID), $deal->customerId);
        self::assertEquals(LeadId::fromString(DealMother::LEAD_ID), $deal->leadId);
        self::assertEquals(SalesRepId::fromString(DealMother::OWNER_ID), $deal->ownerId);
        self::assertEquals(new DealTitle(DealMother::TITLE), $deal->title);
        self::assertCount(4, $deal->releaseEvents());
    }

    /**
     * @return array<string, Closure(Deal): void>
     */
    private static function operations(): array
    {
        return [
            'advance' => static function (Deal $deal): void {
                $deal->advance(self::clock());
            },
            'changeValue' => static function (Deal $deal): void {
                $deal->changeValue(new Money(275000, Currency::EUR), self::clock());
            },
            'win' => static function (Deal $deal): void {
                $deal->win(self::clock());
            },
            'lose' => static function (Deal $deal): void {
                $deal->lose(new LossReason('Too late.'), self::clock());
            },
        ];
    }

    /**
     * @param Closure(Deal): void $operation
     */
    private static function assertRefused(Deal $deal, Closure $operation): Failure
    {
        $before = clone $deal;

        try {
            $operation($deal);
        } catch (Failure $failure) {
            self::assertEquals($before, $deal);
            self::assertSame([], $deal->releaseEvents());

            return $failure;
        }

        self::fail('The operation was allowed.');
    }

    private static function clock(): FixedClock
    {
        return new FixedClock(self::NOW);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW);
    }
}
