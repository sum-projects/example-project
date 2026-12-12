<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Leads\Contracts\Command\CaptureLead;
use App\Leads\Contracts\Command\ConvertLead;
use App\Leads\Contracts\Command\MarkLeadContacted;
use App\Leads\Contracts\Command\QualifyLead;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\Failure\LeadNotQualified;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsTestCase;
use App\Tests\Support\Sql;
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

    public function test_converting_a_lead_stores_exactly_one_lead_converted_event_in_the_outbox(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);
        $before = $this->outboxCount();
        self::mockTime(LeadMother::CLOSED_AT);

        $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));

        self::assertSame($before + 1, $this->outboxCount());
        self::assertSame(1, Sql::int($this->connection(), "SELECT COUNT(*) FROM shared.outbox WHERE headers::jsonb ->> 'type' = 'leads.lead_converted.v1'"));
    }

    public function test_the_lead_converted_event_in_the_outbox_carries_what_the_customer_needs(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);
        self::mockTime(LeadMother::CLOSED_AT);

        $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));

        self::assertSame([
            'leadId' => $id,
            'customerId' => LeadMother::CUSTOMER_ID,
            'dealId' => LeadMother::DEAL_ID,
            'firstName' => 'Ada',
            'lastName' => 'Nowak',
            'email' => 'ada@example.com',
            'companyName' => 'Example Ltd',
            'ownerId' => LeadMother::OWNER_ID,
            'estimatedValueAmount' => 150000,
            'estimatedValueCurrency' => 'EUR',
            'occurredAt' => '2026-11-14T14:00:00Z',
        ], $this->body($this->theLeadConvertedRow()));
    }

    public function test_the_lead_converted_event_in_the_outbox_is_named_and_identified_in_its_headers(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);

        $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));

        $headers = json_decode(Sql::text($this->theLeadConvertedRow(), 'headers'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($headers);
        self::assertSame('leads.lead_converted.v1', $headers['type']);
        self::assertSame('application/json', $headers['Content-Type']);
        self::assertIsString($headers['id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $headers['id']);
    }

    public function test_the_lead_converted_event_of_a_lead_without_a_company_carries_null(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new CaptureLead($id, 'Ada', 'Nowak', LeadMother::EMAIL, null, 'website'));
        $this->commands()->dispatch(new AssignLeadOwner($id, LeadMother::OWNER_ID));
        $this->commands()->dispatch(new MarkLeadContacted($id));
        $this->commands()->dispatch(new QualifyLead($id, 150000, 'EUR'));

        $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));

        self::assertNull($this->body($this->theLeadConvertedRow())['companyName']);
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

    /**
     * @return array<string, mixed>
     */
    private function theLeadConvertedRow(): array
    {
        $row = $this->connection()->fetchAssociative("SELECT * FROM shared.outbox WHERE headers::jsonb ->> 'type' = 'leads.lead_converted.v1'");
        self::assertIsArray($row, 'The lead converted event is in the outbox.');

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function body(array $row): array
    {
        $body = json_decode(Sql::text($row, 'body'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return array_combine(array_map(strval(...), array_keys($body)), $body);
    }
}
