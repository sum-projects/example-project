<?php declare(strict_types=1);

namespace App\Tests\Integration\Leads\Infrastructure;

use App\Leads\Contracts\Query\LeadView;
use App\Leads\Contracts\Query\ListLeads;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\LeadStatus;
use App\Leads\Infrastructure\Persistence\DoctrineLeadRepository;
use App\Leads\Infrastructure\ReadModel\DbalLeadReadModel;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use App\Tests\Support\Leads\LeadBuilder;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class DbalLeadReadModelTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    private const string OTHER_OWNER = '0193a1b2-0000-7000-8000-0000000000a2';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    public function test_a_lead_is_mapped_field_by_field(): void
    {
        $this->store(LeadBuilder::aLead()
            ->withId(LeadMother::ID)
            ->withName('Ada', 'Nowak')
            ->withEmail('ada@example.com')
            ->withCompany('Example Ltd')
            ->withSource(LeadSource::Referral)
            ->withOwner(LeadMother::OWNER_ID)
            ->withEstimatedValue(new Money(150000, Currency::EUR))
            ->inStatus(LeadStatus::Qualified)
            ->build());

        self::assertEquals(new LeadView(
            id: LeadMother::ID,
            firstName: 'Ada',
            lastName: 'Nowak',
            email: 'ada@example.com',
            companyName: 'Example Ltd',
            source: 'referral',
            status: 'qualified',
            ownerId: LeadMother::OWNER_ID,
            estimatedValueAmount: 150000,
            estimatedValueCurrency: 'EUR',
            disqualificationReason: null,
            createdAt: '2026-11-14T10:00:00Z',
            updatedAt: '2026-11-14T13:00:00Z',
        ), $this->readModel()->find(LeadMother::ID));
    }

    public function test_the_optional_fields_of_a_lead_that_has_none_are_null(): void
    {
        $this->store(LeadBuilder::aLead()->withId(LeadMother::ID)->withCompany(null)->build());

        $view = $this->readModel()->find(LeadMother::ID);

        self::assertNotNull($view);
        self::assertNull($view->companyName);
        self::assertNull($view->ownerId);
        self::assertNull($view->estimatedValueAmount);
        self::assertNull($view->estimatedValueCurrency);
        self::assertNull($view->disqualificationReason);
        self::assertSame('new', $view->status);
    }

    public function test_a_disqualified_lead_shows_its_reason_and_the_moment_it_was_closed(): void
    {
        $this->store(LeadBuilder::aLead()->withId(LeadMother::ID)->withReason('No budget this year.')->inStatus(LeadStatus::Disqualified)->build());

        $view = $this->readModel()->find(LeadMother::ID);

        self::assertSame('No budget this year.', $view?->disqualificationReason);
        self::assertSame('2026-11-14T14:00:00Z', $view->updatedAt);
    }

    public function test_an_amount_beyond_32_bits_is_not_cut(): void
    {
        $amount = 9_007_199_254_740_993_000;
        $this->store(LeadBuilder::aLead()->withId(LeadMother::ID)->withEstimatedValue(new Money($amount, Currency::USD))->inStatus(LeadStatus::Qualified)->build());

        $view = $this->readModel()->find(LeadMother::ID);

        self::assertSame($amount, $view?->estimatedValueAmount);
        self::assertSame('USD', $view->estimatedValueCurrency);
    }

    public function test_a_lead_nobody_stored_is_not_found(): void
    {
        $this->store(LeadBuilder::aLead()->build());

        self::assertNull($this->readModel()->find('0193a1b2-0000-7000-8000-0000000000ff'));
    }

    public function test_the_times_are_in_utc_whatever_the_zone_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $this->store(LeadBuilder::aLead()->withId(LeadMother::ID)->capturedAt('2026-11-14T23:30:00+00:00')->build());
        $this->connection()->executeStatement("SET TIME ZONE 'America/Los_Angeles'");

        $view = $this->readModel()->find(LeadMother::ID);

        self::assertSame('2026-11-14T23:30:00Z', $view?->createdAt);
        self::assertSame('2026-11-14T23:30:00Z', $view->updatedAt);
        self::assertSame('2026-11-14T23:30:00Z', $this->readModel()->list(new ListLeads())->items[0]->createdAt);
    }

    public function test_an_empty_table_is_an_empty_list_with_a_total_of_zero(): void
    {
        $list = $this->readModel()->list(new ListLeads());

        self::assertSame([], $list->items);
        self::assertSame(1, $list->page);
        self::assertSame(20, $list->perPage);
        self::assertSame(0, $list->total);
    }

    public function test_the_list_is_filtered_by_status(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['contacted'], $this->emails(new ListLeads(status: 'contacted')));
        self::assertSame(['converted'], $this->emails(new ListLeads(status: 'converted')));
    }

    public function test_the_list_is_filtered_by_owner(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['other-owner'], $this->emails(new ListLeads(ownerId: self::OTHER_OWNER)));
    }

    public function test_an_upper_case_owner_identifier_finds_the_leads_of_the_owner(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['other-owner'], $this->emails(new ListLeads(ownerId: strtoupper(self::OTHER_OWNER))));
    }

    public function test_the_list_is_filtered_by_source(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['event'], $this->emails(new ListLeads(source: 'event')));
    }

    public function test_the_filters_are_combined_with_and(): void
    {
        $this->storeOneOfEach();

        self::assertSame(['contacted'], $this->emails(new ListLeads(status: 'contacted', ownerId: LeadMother::OWNER_ID, source: 'website')));
        self::assertSame([], $this->emails(new ListLeads(status: 'contacted', ownerId: self::OTHER_OWNER)));
        self::assertSame([], $this->emails(new ListLeads(status: 'contacted', source: 'event')));
    }

    public function test_the_total_counts_the_leads_that_match_and_not_those_of_the_page(): void
    {
        $this->storeOneOfEach();

        $list = $this->readModel()->list(new ListLeads(source: 'website', perPage: 1));

        self::assertCount(1, $list->items);
        self::assertSame(3, $list->total);
    }

    public function test_the_list_runs_from_the_newest_lead_to_the_oldest(): void
    {
        $this->store(LeadBuilder::aLead()->withEmail('oldest@example.com')->capturedAt('2026-11-14T10:00:00Z')->build());
        $this->store(LeadBuilder::aLead()->withEmail('newest@example.com')->capturedAt('2026-11-14T12:00:00Z')->build());
        $this->store(LeadBuilder::aLead()->withEmail('middle@example.com')->capturedAt('2026-11-14T11:00:00Z')->build());

        self::assertSame(['newest', 'middle', 'oldest'], $this->emails(new ListLeads()));
    }

    public function test_leads_of_one_second_are_ordered_by_identifier_from_the_greatest(): void
    {
        foreach ([2, 3, 1] as $n) {
            $this->store(LeadBuilder::aLead()->withId(\sprintf('0193a1b2-0000-7000-8000-00000000000%d', $n))->withEmail($n.'@example.com')->capturedAt('2026-11-14T10:00:00Z')->build());
        }

        self::assertSame(['3', '2', '1'], $this->emails(new ListLeads()));
    }

    public function test_the_order_does_not_change_between_pages_of_leads_of_one_second(): void
    {
        foreach (range(1, 5) as $n) {
            $this->store(LeadBuilder::aLead()->withId(\sprintf('0193a1b2-0000-7000-8000-00000000000%d', $n))->withEmail($n.'@example.com')->capturedAt('2026-11-14T10:00:00Z')->build());
        }

        $seen = [
            ...$this->emails(new ListLeads(page: 1, perPage: 2)),
            ...$this->emails(new ListLeads(page: 2, perPage: 2)),
            ...$this->emails(new ListLeads(page: 3, perPage: 2)),
        ];

        self::assertSame(['5', '4', '3', '2', '1'], $seen);
    }

    public function test_a_page_carries_its_number_its_size_and_the_total(): void
    {
        foreach (range(1, 5) as $n) {
            $this->store(LeadBuilder::aLead()->withEmail($n.'@example.com')->capturedAt('2026-11-14T1'.$n.':00:00Z')->build());
        }

        $list = $this->readModel()->list(new ListLeads(page: 2, perPage: 2));

        self::assertSame(['3', '2'], array_map(static fn (LeadView $view): string => explode('@', $view->email)[0], $list->items));
        self::assertSame(2, $list->page);
        self::assertSame(2, $list->perPage);
        self::assertSame(5, $list->total);
    }

    public function test_the_last_page_holds_what_is_left(): void
    {
        foreach (range(1, 5) as $n) {
            $this->store(LeadBuilder::aLead()->withEmail($n.'@example.com')->capturedAt('2026-11-14T1'.$n.':00:00Z')->build());
        }

        self::assertSame(['1'], $this->emails(new ListLeads(page: 3, perPage: 2)));
    }

    public function test_a_page_past_the_end_is_empty_and_still_has_the_total(): void
    {
        foreach (range(1, 3) as $n) {
            $this->store(LeadBuilder::aLead()->withEmail($n.'@example.com')->build());
        }

        $list = $this->readModel()->list(new ListLeads(page: 9, perPage: 20));

        self::assertSame([], $list->items);
        self::assertSame(9, $list->page);
        self::assertSame(3, $list->total);
    }

    public function test_a_filter_that_matches_nothing_is_an_empty_list(): void
    {
        $this->store(LeadBuilder::aLead()->build());

        $list = $this->readModel()->list(new ListLeads(status: 'converted'));

        self::assertSame([], $list->items);
        self::assertSame(0, $list->total);
    }

    /**
     * Five leads, the local part of the address saying which is which: new (website, no owner), contacted and
     * converted (website, owner A), event (source event, new) and other-owner (source other, new, owner B).
     */
    private function storeOneOfEach(): void
    {
        $this->store(LeadBuilder::aLead()->withEmail('new@example.com')->capturedAt('2026-11-14T10:00:00Z')->build());
        $this->store(LeadBuilder::aLead()->withEmail('contacted@example.com')->capturedAt('2026-11-14T11:00:00Z')->inStatus(LeadStatus::Contacted)->build());
        $this->store(LeadBuilder::aLead()->withEmail('converted@example.com')->capturedAt('2026-11-14T12:00:00Z')->inStatus(LeadStatus::Converted)->build());
        $this->store(LeadBuilder::aLead()->withEmail('event@example.com')->withSource(LeadSource::Event)->capturedAt('2026-11-14T13:00:00Z')->build());
        $this->store(LeadBuilder::aLead()->withEmail('other-owner@example.com')->withOwner(self::OTHER_OWNER)->withSource(LeadSource::Other)->capturedAt('2026-11-14T14:00:00Z')->build());
    }

    /**
     * @return list<string> the part of the address before the "@", from the first of the page
     */
    private function emails(ListLeads $query): array
    {
        return array_map(static fn (LeadView $view): string => explode('@', $view->email)[0], $this->readModel()->list($query)->items);
    }

    private function store(Lead $lead): void
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        new DoctrineLeadRepository($manager)->save($lead);
        $manager->flush();
        $manager->clear();
    }

    private function readModel(): DbalLeadReadModel
    {
        return new DbalLeadReadModel($this->connection());
    }
}
