<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Command\DisqualifyLead;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class DisqualifyLeadTest extends LeadsTestCase
{
    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideOpenStatuses(): iterable
    {
        yield 'new' => [LeadStatus::New];
        yield 'contacted' => [LeadStatus::Contacted];
        yield 'qualified' => [LeadStatus::Qualified];
    }

    #[DataProvider('provideOpenStatuses')]
    public function test_disqualifying_an_open_lead_closes_it_with_the_reason(LeadStatus $status): void
    {
        $id = $this->leadInStatus($status);
        self::mockTime(LeadMother::CLOSED_AT);

        $this->commands()->dispatch(new DisqualifyLead($id, '  No budget this year. '));

        $view = $this->view($id);
        self::assertSame('disqualified', $view->status);
        self::assertSame('No budget this year.', $view->disqualificationReason);
        self::assertSame('2026-11-14T14:00:00Z', $view->updatedAt);
    }

    public function test_a_reason_with_line_breaks_is_kept_as_written(): void
    {
        $id = $this->captured();

        $this->commands()->dispatch(new DisqualifyLead($id, "No budget.\nCall back in spring."));

        self::assertSame("No budget.\nCall back in spring.", $this->view($id)->disqualificationReason);
    }

    public function test_disqualifying_keeps_the_owner_and_the_estimated_value(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);

        $this->commands()->dispatch(new DisqualifyLead($id, 'Lost to a competitor.'));

        $view = $this->view($id);
        self::assertSame(LeadMother::OWNER_ID, $view->ownerId);
        self::assertSame(150000, $view->estimatedValueAmount);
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
    public function test_a_closed_lead_cannot_be_disqualified_and_is_left_as_it_was(LeadStatus $status): void
    {
        $id = $this->leadInStatus($status);
        $before = $this->view($id);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new DisqualifyLead($id, 'Another reason.')));

        self::assertInstanceOf(LeadAlreadyClosed::class, $refusal);
        self::assertEquals($before, $this->view($id));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideReasonsThatAreRefused(): iterable
    {
        yield 'nothing' => [''];
        yield 'only spaces' => ['   '];
        yield 'more than 500 characters' => [str_repeat('ż', 501)];
        yield 'a control character' => ["No\x07budget"];
    }

    #[DataProvider('provideReasonsThatAreRefused')]
    public function test_a_reason_that_breaks_the_constraints_is_refused_and_the_lead_stays_open(string $reason): void
    {
        $id = $this->captured();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new DisqualifyLead($id, $reason)));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame('reason', self::violationsOf($refusal)[0][0]);
        self::assertSame('new', $this->view($id)->status);
    }

    public function test_a_lead_nobody_captured_is_not_found(): void
    {
        self::assertInstanceOf(LeadNotFound::class, $this->refusal(fn () => $this->commands()->dispatch(new DisqualifyLead($this->uuid(), 'Reason.'))));
    }
}
