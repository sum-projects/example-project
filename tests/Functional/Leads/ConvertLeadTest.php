<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Command\ConvertLead;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\Failure\LeadNotQualified;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ConvertLeadTest extends LeadsTestCase
{
    public function test_converting_a_qualified_lead_closes_it_and_keeps_what_it_had(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);
        self::mockTime(LeadMother::CLOSED_AT);

        $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));

        $view = $this->view($id);
        self::assertSame('converted', $view->status);
        self::assertSame(LeadMother::OWNER_ID, $view->ownerId);
        self::assertSame(150000, $view->estimatedValueAmount);
        self::assertSame('EUR', $view->estimatedValueCurrency);
        self::assertSame('2026-11-14T14:00:00Z', $view->updatedAt);
    }

    /**
     * M3 only. The integration event `leads.lead_converted.v1` (LeadConvertedV1) comes with M4: when it does,
     * replace this test by one that finds one row in `shared.outbox` with that name and the payload of
     * docs/02-domain-model.md ("Integration events").
     */
    public function test_converting_a_lead_publishes_nothing_yet(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);
        $before = $this->outboxCount();

        $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));

        self::assertSame($before, $this->outboxCount());
    }

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideStatusesThatAreNotQualified(): iterable
    {
        yield 'new' => [LeadStatus::New];
        yield 'contacted' => [LeadStatus::Contacted];
    }

    #[DataProvider('provideStatusesThatAreNotQualified')]
    public function test_a_lead_that_is_not_qualified_cannot_be_converted_and_is_left_as_it_was(LeadStatus $status): void
    {
        $id = $this->leadInStatus($status);
        $before = $this->view($id);
        $outbox = $this->outboxCount();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID)));

        self::assertInstanceOf(LeadNotQualified::class, $refusal);
        self::assertEquals($before, $this->view($id));
        self::assertSame($outbox, $this->outboxCount());
    }

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideClosedStatuses(): iterable
    {
        yield 'converted' => [LeadStatus::Converted];
        yield 'disqualified' => [LeadStatus::Disqualified];
    }

    #[DataProvider('provideClosedStatuses')]
    public function test_a_closed_lead_cannot_be_converted(LeadStatus $status): void
    {
        $id = $this->leadInStatus($status);

        self::assertInstanceOf(LeadAlreadyClosed::class, $this->refusal(fn () => $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID))));
    }

    public function test_identifiers_that_are_no_uuid_v7_are_refused_and_the_lead_stays_qualified(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ConvertLead($id, 'customer', '0b3d2c9e-4d5a-4b0e-8c1d-9a7e6f5d4c3b')));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame(['customerId', 'dealId'], array_column(self::violationsOf($refusal), 0));
        self::assertSame('qualified', $this->view($id)->status);
    }

    public function test_a_lead_nobody_captured_is_not_found(): void
    {
        self::assertInstanceOf(LeadNotFound::class, $this->refusal(fn () => $this->commands()->dispatch(new ConvertLead($this->uuid(), LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID))));
    }
}
