<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Command\QualifyLead;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadNotContacted;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Domain\Failure\InvalidValue;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class QualifyLeadTest extends LeadsTestCase
{
    public function test_qualifying_a_contacted_lead_stores_the_estimated_value_and_moves_the_status(): void
    {
        $id = $this->leadInStatus(LeadStatus::Contacted);
        self::mockTime(LeadMother::QUALIFIED_AT);

        $this->commands()->dispatch(new QualifyLead($id, 150000, 'EUR'));

        $view = $this->view($id);
        self::assertSame('qualified', $view->status);
        self::assertSame(150000, $view->estimatedValueAmount);
        self::assertSame('EUR', $view->estimatedValueCurrency);
        self::assertSame('2026-11-14T13:00:00Z', $view->updatedAt);
    }

    public function test_an_amount_beyond_32_bits_is_kept(): void
    {
        $id = $this->leadInStatus(LeadStatus::Contacted);

        $this->commands()->dispatch(new QualifyLead($id, 10_000_000_000_000, 'USD'));

        self::assertSame(10_000_000_000_000, $this->view($id)->estimatedValueAmount);
    }

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideStatusesThatCannotBeQualified(): iterable
    {
        yield 'new' => [LeadStatus::New];
        yield 'qualified' => [LeadStatus::Qualified];
    }

    #[DataProvider('provideStatusesThatCannotBeQualified')]
    public function test_a_lead_that_was_not_contacted_or_is_qualified_already_is_refused_and_left_as_it_was(LeadStatus $status): void
    {
        $id = $this->leadInStatus($status);
        $before = $this->view($id);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new QualifyLead($id, 999, 'PLN')));

        self::assertInstanceOf(LeadNotContacted::class, $refusal);
        self::assertEquals($before, $this->view($id));
    }

    public function test_a_closed_lead_cannot_be_qualified(): void
    {
        $id = $this->leadInStatus(LeadStatus::Disqualified);

        self::assertInstanceOf(LeadAlreadyClosed::class, $this->refusal(fn () => $this->commands()->dispatch(new QualifyLead($id, 1, 'EUR'))));
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function provideValuesThatAreRefused(): iterable
    {
        yield 'zero' => [0, 'EUR', 'estimatedValueAmount'];
        yield 'a negative amount' => [-1, 'EUR', 'estimatedValueAmount'];
        yield 'a currency in lower case' => [100, 'eur', 'estimatedValueCurrency'];
        yield 'a currency of two letters' => [100, 'EU', 'estimatedValueCurrency'];
        yield 'no currency' => [100, '', 'estimatedValueCurrency'];
    }

    #[DataProvider('provideValuesThatAreRefused')]
    public function test_a_value_that_breaks_the_constraints_is_reported_by_property_and_the_lead_is_left_as_it_was(int $amount, string $currency, string $property): void
    {
        $id = $this->leadInStatus(LeadStatus::Contacted);
        $before = $this->view($id);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new QualifyLead($id, $amount, $currency)));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertContains($property, array_column(self::violationsOf($refusal), 0));
        self::assertEquals($before, $this->view($id));
    }

    public function test_a_currency_that_has_the_shape_but_does_not_exist_is_refused_as_an_invalid_value(): void
    {
        $id = $this->leadInStatus(LeadStatus::Contacted);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new QualifyLead($id, 100, 'QQQ')));

        self::assertInstanceOf(InvalidValue::class, $refusal);
        self::assertSame('contacted', $this->view($id)->status);
    }

    public function test_a_lead_nobody_captured_is_not_found(): void
    {
        self::assertInstanceOf(LeadNotFound::class, $this->refusal(fn () => $this->commands()->dispatch(new QualifyLead($this->uuid(), 100, 'EUR'))));
    }
}
