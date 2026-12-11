<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class AssignLeadOwnerTest extends LeadsTestCase
{
    public function test_assigning_an_owner_sets_it_and_moves_the_update_time_but_not_the_status(): void
    {
        $id = $this->captured();
        self::mockTime(LeadMother::ASSIGNED_AT);

        $this->commands()->dispatch(new AssignLeadOwner($id, LeadMother::OWNER_ID));

        $view = $this->view($id);
        self::assertSame(LeadMother::OWNER_ID, $view->ownerId);
        self::assertSame('new', $view->status);
        self::assertSame('2026-11-14T10:00:00Z', $view->createdAt);
        self::assertSame('2026-11-14T11:00:00Z', $view->updatedAt);
    }

    public function test_assigning_a_different_owner_replaces_the_first(): void
    {
        $id = $this->captured();
        $this->commands()->dispatch(new AssignLeadOwner($id, LeadMother::OWNER_ID));

        $this->commands()->dispatch(new AssignLeadOwner($id, '0193a1b2-0000-7000-8000-0000000000a2'));

        self::assertSame('0193a1b2-0000-7000-8000-0000000000a2', $this->view($id)->ownerId);
    }

    public function test_assigning_the_current_owner_again_changes_nothing(): void
    {
        $id = $this->captured();
        $this->commands()->dispatch(new AssignLeadOwner($id, LeadMother::OWNER_ID));
        $before = $this->view($id);
        self::mockTime('2026-11-14T18:00:00Z');

        $this->commands()->dispatch(new AssignLeadOwner($id, strtoupper(LeadMother::OWNER_ID)));

        self::assertEquals($before, $this->view($id));
    }

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideOpenStatuses(): iterable
    {
        yield 'contacted' => [LeadStatus::Contacted];
        yield 'qualified' => [LeadStatus::Qualified];
    }

    #[DataProvider('provideOpenStatuses')]
    public function test_an_owner_can_be_assigned_while_the_lead_is_open_and_the_status_stays(LeadStatus $status): void
    {
        $id = $this->leadInStatus($status);

        $this->commands()->dispatch(new AssignLeadOwner($id, '0193a1b2-0000-7000-8000-0000000000a2'));

        self::assertSame($status->value, $this->view($id)->status);
        self::assertSame('0193a1b2-0000-7000-8000-0000000000a2', $this->view($id)->ownerId);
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
    public function test_a_closed_lead_refuses_an_owner_and_is_left_as_it_was(LeadStatus $status): void
    {
        $id = $this->leadInStatus($status);
        $before = $this->view($id);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new AssignLeadOwner($id, '0193a1b2-0000-7000-8000-0000000000a2')));

        self::assertInstanceOf(LeadAlreadyClosed::class, $refusal);
        self::assertEquals($before, $this->view($id));
    }

    public function test_a_lead_nobody_captured_is_not_found(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new AssignLeadOwner($this->uuid(), LeadMother::OWNER_ID)));

        self::assertInstanceOf(LeadNotFound::class, $refusal);
    }

    public function test_an_owner_that_is_no_uuid_v7_is_refused_and_the_lead_is_left_as_it_was(): void
    {
        $id = $this->captured();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new AssignLeadOwner($id, 'someone')));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame('ownerId', self::violationsOf($refusal)[0][0]);
        self::assertNull($this->view($id)->ownerId);
    }
}
