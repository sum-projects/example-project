<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Leads\Contracts\Command\MarkLeadContacted;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadHasNoOwner;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\Failure\LeadNotNew;
use App\Leads\Domain\LeadStatus;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class MarkLeadContactedTest extends LeadsTestCase
{
    public function test_marking_a_lead_with_an_owner_as_contacted_moves_its_status_and_update_time(): void
    {
        $id = $this->captured();
        $this->commands()->dispatch(new AssignLeadOwner($id, LeadMother::OWNER_ID));
        self::mockTime(LeadMother::CONTACTED_AT);

        $this->commands()->dispatch(new MarkLeadContacted($id));

        $view = $this->view($id);
        self::assertSame('contacted', $view->status);
        self::assertSame('2026-11-14T12:00:00Z', $view->updatedAt);
    }

    public function test_a_lead_without_an_owner_cannot_be_marked_and_stays_new(): void
    {
        $id = $this->captured();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new MarkLeadContacted($id)));

        self::assertInstanceOf(LeadHasNoOwner::class, $refusal);
        self::assertSame('new', $this->view($id)->status);
    }

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideStatusesAfterNew(): iterable
    {
        yield 'contacted' => [LeadStatus::Contacted];
        yield 'qualified' => [LeadStatus::Qualified];
    }

    #[DataProvider('provideStatusesAfterNew')]
    public function test_a_lead_that_is_no_longer_new_cannot_be_marked_again_and_is_left_as_it_was(LeadStatus $status): void
    {
        $id = $this->leadInStatus($status);
        $before = $this->view($id);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new MarkLeadContacted($id)));

        self::assertInstanceOf(LeadNotNew::class, $refusal);
        self::assertEquals($before, $this->view($id));
    }

    public function test_a_closed_lead_cannot_be_marked(): void
    {
        $id = $this->leadInStatus(LeadStatus::Disqualified);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new MarkLeadContacted($id)));

        self::assertInstanceOf(LeadAlreadyClosed::class, $refusal);
        self::assertSame('disqualified', $this->view($id)->status);
    }

    public function test_a_lead_nobody_captured_is_not_found(): void
    {
        self::assertInstanceOf(LeadNotFound::class, $this->refusal(fn () => $this->commands()->dispatch(new MarkLeadContacted($this->uuid()))));
    }
}
