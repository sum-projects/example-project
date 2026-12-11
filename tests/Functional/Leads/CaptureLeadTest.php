<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Command\CaptureLead;
use App\Leads\Domain\Failure\LeadEmailAlreadyTaken;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Leads\BlindableUniqueLeadEmailSpecification;
use App\Tests\Support\Leads\LeadsTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class CaptureLeadTest extends LeadsTestCase
{
    public function test_capturing_a_lead_stores_a_new_lead_that_can_be_read_back(): void
    {
        $id = $this->uuid();

        $this->commands()->dispatch(new CaptureLead($id, 'Ada', 'Nowak', 'ada@example.com', 'Example Ltd', 'referral'));

        $view = $this->view($id);
        self::assertSame($id, $view->id);
        self::assertSame('Ada', $view->firstName);
        self::assertSame('Nowak', $view->lastName);
        self::assertSame('ada@example.com', $view->email);
        self::assertSame('Example Ltd', $view->companyName);
        self::assertSame('referral', $view->source);
        self::assertSame('new', $view->status);
        self::assertNull($view->ownerId);
        self::assertNull($view->estimatedValueAmount);
        self::assertNull($view->estimatedValueCurrency);
        self::assertNull($view->disqualificationReason);
        self::assertSame('2026-11-14T10:00:00Z', $view->createdAt);
        self::assertSame('2026-11-14T10:00:00Z', $view->updatedAt);
    }

    public function test_a_lead_without_a_company_has_none(): void
    {
        $id = $this->uuid();

        $this->commands()->dispatch(new CaptureLead($id, 'Ada', 'Nowak', 'ada@example.com', null, 'website'));

        self::assertNull($this->view($id)->companyName);
    }

    public function test_names_and_the_email_are_stored_as_the_domain_normalises_them(): void
    {
        $id = $this->uuid();

        $this->commands()->dispatch(new CaptureLead($id, '  Ada ', "\u{00A0}Nowak\n", ' Ada.Nowak@Example.COM ', ' Example Ltd ', 'website'));

        $view = $this->view($id);
        self::assertSame('Ada', $view->firstName);
        self::assertSame('Nowak', $view->lastName);
        self::assertSame('ada.nowak@example.com', $view->email);
        self::assertSame('Example Ltd', $view->companyName);
    }

    public function test_capturing_a_lead_with_the_address_of_an_open_lead_is_refused_and_stores_nothing(): void
    {
        $this->captured(email: 'ada@example.com');

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new CaptureLead($this->uuid(), 'Grace', 'Hopper', 'ADA@example.com', null, 'website')));

        self::assertInstanceOf(LeadEmailAlreadyTaken::class, $refusal);
        self::assertSame(1, $this->leadCount());
    }

    public function test_the_address_of_a_closed_lead_can_be_captured_again(): void
    {
        $this->leadInStatus(LeadStatus::Disqualified, 'ada@example.com');

        $id = $this->captured(email: 'ada@example.com');

        self::assertSame('new', $this->view($id)->status);
        self::assertSame(2, $this->leadCount());
    }

    public function test_capturing_with_invalid_values_reports_each_of_them_and_stores_nothing(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new CaptureLead($this->uuid(), '', 'Nowak', 'not-an-email', null, 'newsletter')));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        $properties = array_column(self::violationsOf($refusal), 0);
        self::assertContains('firstName', $properties);
        self::assertContains('email', $properties);
        self::assertContains('source', $properties);
        self::assertNotContains('lastName', $properties);
        self::assertSame(0, $this->leadCount());
    }

    public function test_capturing_with_an_identifier_that_is_no_uuid_v7_is_refused(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new CaptureLead('0b3d2c9e-4d5a-4b0e-8c1d-9a7e6f5d4c3b', 'Ada', 'Nowak', 'ada@example.com', null, 'website')));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame('leadId', self::violationsOf($refusal)[0][0]);
        self::assertSame(0, $this->leadCount());
    }

    public function test_capturing_a_lead_under_an_identifier_that_is_taken_is_an_unexpected_error_and_no_domain_failure(): void
    {
        $id = $this->captured(email: 'ada@example.com');

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new CaptureLead($id, 'Grace', 'Hopper', 'grace@example.com', null, 'website')));

        self::assertInstanceOf(UniqueConstraintViolationException::class, $refusal);
        self::assertSame(1, $this->leadCount());
    }

    public function test_a_capture_that_the_check_let_through_is_stopped_by_the_unique_index_as_the_same_failure(): void
    {
        $this->captured(email: 'ada@example.com');
        $this->specification()->blind();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new CaptureLead($this->uuid(), 'Grace', 'Hopper', 'ada@example.com', null, 'website')));

        self::assertInstanceOf(LeadEmailAlreadyTaken::class, $refusal);
        self::assertSame('lead-email-already-taken', $refusal->failureCode);
        self::assertNull($refusal->getPrevious());
        self::assertStringNotContainsString('ada@example.com', $refusal->getMessage());
        self::assertSame(1, $this->leadCount());
    }

    public function test_after_the_unique_index_refused_a_capture_the_next_one_works(): void
    {
        $this->captured(email: 'ada@example.com');
        $this->specification()->blind();
        $this->refusal(fn () => $this->commands()->dispatch(new CaptureLead($this->uuid(), 'Grace', 'Hopper', 'ada@example.com', null, 'website')));

        $id = $this->captured(email: 'grace@example.com');

        self::assertSame('grace@example.com', $this->view($id)->email);
        self::assertSame(2, $this->leadCount());
    }

    private function specification(): BlindableUniqueLeadEmailSpecification
    {
        $specification = $this->service(BlindableUniqueLeadEmailSpecification::class);
        self::assertInstanceOf(BlindableUniqueLeadEmailSpecification::class, $specification);

        return $specification;
    }
}
