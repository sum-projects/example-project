<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Query\GetLead;
use App\Leads\Contracts\Query\LeadView;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsTestCase;

final class GetLeadTest extends LeadsTestCase
{
    public function test_a_lead_is_answered_with_its_view(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);

        $view = $this->queries()->ask(new GetLead($id), LeadView::class);

        self::assertSame($id, $view->id);
        self::assertSame('qualified', $view->status);
        self::assertSame(LeadMother::OWNER_ID, $view->ownerId);
        self::assertSame(150000, $view->estimatedValueAmount);
    }

    public function test_a_lead_is_found_by_an_identifier_in_upper_case(): void
    {
        $id = $this->captured();

        self::assertSame($id, $this->view(strtoupper($id))->id);
    }

    public function test_a_lead_nobody_captured_is_not_found_and_not_null(): void
    {
        $refusal = $this->refusal(fn () => $this->view($this->uuid()));

        self::assertInstanceOf(LeadNotFound::class, $refusal);
        self::assertSame('lead-not-found', $refusal->failureCode);
    }

    public function test_an_identifier_that_is_no_uuid_v7_is_a_validation_failure(): void
    {
        $refusal = $this->refusal(fn () => $this->view('not-an-id'));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame('leadId', self::violationsOf($refusal)[0][0]);
    }
}
