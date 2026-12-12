<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Sales\Contracts\Command\ChangeDealValue;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealCurrencyMismatch;
use App\Sales\Domain\Failure\DealNotFound;
use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Domain\Failure\UnknownCurrency;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\SalesTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ChangeDealValueTest extends SalesTestCase
{
    public function test_changing_the_value_replaces_the_amount_and_keeps_the_currency_and_the_stage(): void
    {
        $id = $this->dealInStage(DealStage::Proposal);
        self::mockTime('2026-11-20T09:15:00Z');

        $this->commands()->dispatch(new ChangeDealValue($id, 220000, 'EUR'));

        $view = $this->deal($id);
        self::assertSame(220000, $view->valueAmount);
        self::assertSame('EUR', $view->valueCurrency);
        self::assertSame('proposal', $view->stage);
        self::assertSame('2026-11-20T09:15:00Z', $view->updatedAt);
    }

    public function test_the_value_of_a_deal_in_negotiation_can_be_changed(): void
    {
        $id = $this->dealInStage(DealStage::Negotiation);

        $this->commands()->dispatch(new ChangeDealValue($id, 1, 'EUR'));

        self::assertSame(1, $this->deal($id)->valueAmount);
    }

    public function test_sending_the_value_the_deal_already_has_changes_nothing(): void
    {
        $id = $this->opened();
        $before = $this->deal($id);
        self::mockTime('2026-11-20T09:15:00Z');

        $this->commands()->dispatch(new ChangeDealValue($id, $before->valueAmount, $before->valueCurrency));

        self::assertEquals($before, $this->deal($id));
    }

    public function test_changing_the_value_stores_one_request_to_project_the_deal_and_no_integration_event(): void
    {
        $id = $this->opened();
        $this->emptyTheOutbox();

        $this->commands()->dispatch(new ChangeDealValue($id, 220000, 'EUR'));

        self::assertSame([['name' => DealsIndex::DEAL_PROJECTION_DUE, 'body' => ['dealId' => $id]]], $this->outboxMessages());
    }

    public function test_sending_the_value_the_deal_already_has_stores_nothing_in_the_outbox(): void
    {
        $id = $this->opened();
        $before = $this->deal($id);
        $this->emptyTheOutbox();

        $this->commands()->dispatch(new ChangeDealValue($id, $before->valueAmount, $before->valueCurrency));

        self::assertSame([], $this->outboxMessages());
    }

    public function test_a_value_in_another_currency_is_refused_and_the_deal_keeps_its_value(): void
    {
        $id = $this->opened();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ChangeDealValue($id, 220000, 'PLN')));

        self::assertInstanceOf(DealCurrencyMismatch::class, $refusal);
        self::assertSame('deal-currency-mismatch', $refusal->failureCode);
        self::assertSame([150000, 'EUR'], [$this->deal($id)->valueAmount, $this->deal($id)->valueCurrency]);
    }

    public function test_a_code_that_is_no_active_currency_is_an_unknown_currency_failure(): void
    {
        $id = $this->opened();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ChangeDealValue($id, 220000, 'XXZ')));

        self::assertInstanceOf(UnknownCurrency::class, $refusal);
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function provideValuesThatAreRefused(): iterable
    {
        yield 'a zero amount' => [0, 'EUR', 'valueAmount'];
        yield 'a negative amount' => [-5, 'EUR', 'valueAmount'];
        yield 'a currency in lower case' => [100, 'eur', 'valueCurrency'];
        yield 'an empty currency' => [100, '', 'valueCurrency'];
    }

    #[DataProvider('provideValuesThatAreRefused')]
    public function test_a_value_that_breaks_the_constraints_is_a_validation_failure_naming_the_property(int $amount, string $currency, string $property): void
    {
        $id = $this->opened();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ChangeDealValue($id, $amount, $currency)));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertContains($property, array_map(static fn ($violation): string => $violation->property, $refusal->violations));
    }

    public function test_a_won_deal_keeps_its_value(): void
    {
        $id = $this->dealInStage(DealStage::Won);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ChangeDealValue($id, 220000, 'EUR')));

        self::assertInstanceOf(DealAlreadyClosed::class, $refusal);
        self::assertSame(150000, $this->deal($id)->valueAmount);
    }

    public function test_a_deal_nobody_opened_is_not_found(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ChangeDealValue($this->uuid(), 100, 'EUR')));

        self::assertInstanceOf(DealNotFound::class, $refusal);
    }
}
