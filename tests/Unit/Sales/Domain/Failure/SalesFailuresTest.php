<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain\Failure;

use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealAlreadyInNegotiation;
use App\Sales\Domain\Failure\DealAlreadyOpened;
use App\Sales\Domain\Failure\DealCurrencyMismatch;
use App\Sales\Domain\Failure\DealNotFound;
use App\Sales\Domain\Failure\DealNotInNegotiation;
use App\Sales\Domain\Failure\DealValueNotPositive;
use App\Sales\Domain\Failure\InvalidDealTitle;
use App\Sales\Domain\Failure\InvalidLossReason;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\Conflict;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\InvalidValue;
use App\Shared\Domain\Failure\NotFound;
use App\Tests\Support\Sales\DealMother;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SalesFailuresTest extends TestCase
{
    /**
     * @return iterable<string, array{Failure, class-string<Failure>}>
     */
    public static function failures(): iterable
    {
        yield 'deal-not-found' => [DealNotFound::withId(DealId::fromString(DealMother::ID)), NotFound::class];
        yield 'deal-already-closed' => [DealAlreadyClosed::becauseInStage(DealStage::Won), Conflict::class];
        yield 'deal-already-in-negotiation' => [DealAlreadyInNegotiation::becauseOnlyWonOrLostFromThere(), Conflict::class];
        yield 'deal-not-in-negotiation' => [DealNotInNegotiation::becauseInStage(DealStage::Discovery), Conflict::class];
        yield 'deal-already-opened' => [DealAlreadyOpened::byAConcurrentOpening(), Conflict::class];
        yield 'deal-value-not-positive' => [DealValueNotPositive::becauseZeroOrLess(), InvalidValue::class];
        yield 'deal-currency-mismatch' => [DealCurrencyMismatch::becauseDealIsIn(Currency::EUR, Currency::PLN), InvalidValue::class];
        yield 'invalid-deal-title' => [InvalidDealTitle::becauseMalformed(), InvalidValue::class];
        yield 'invalid-loss-reason' => [InvalidLossReason::becauseMalformed(), InvalidValue::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('failures')]
    public function test_a_failure_has_the_type_and_the_code_of_the_domain_model(Failure $failure, string $type): void
    {
        self::assertInstanceOf($type, $failure);
        self::assertSame($this->dataName(), $failure->failureCode);
    }

    public function test_a_deal_opened_at_the_same_time_is_reported_without_personal_data(): void
    {
        self::assertSame(
            'A deal with the identifier was opened at the same time.',
            DealAlreadyOpened::byAConcurrentOpening()->getMessage(),
        );
    }

    public function test_a_missing_deal_is_reported_by_its_identifier(): void
    {
        self::assertSame(
            'No deal has the identifier "0193a1b2-0000-7000-8000-0000000000d1".',
            DealNotFound::withId(DealId::fromString(DealMother::ID))->getMessage(),
        );
    }

    public function test_a_currency_mismatch_names_the_currency_of_the_deal_first(): void
    {
        self::assertSame(
            'The deal is in PLN; its value cannot be changed to a value in USD.',
            DealCurrencyMismatch::becauseDealIsIn(Currency::PLN, Currency::USD)->getMessage(),
        );
    }
}
