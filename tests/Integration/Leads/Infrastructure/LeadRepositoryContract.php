<?php declare(strict_types=1);

namespace App\Tests\Integration\Leads\Infrastructure;

use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\LeadStatus;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Leads\LeadBuilder;
use App\Tests\Support\Leads\LeadMother;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What every implementation of the repository does the same: it keeps a lead with every value
 * object and hands it back as it was stored. The in-memory and the Doctrine one run these; a test
 * class uses this trait and says how to store a lead.
 */
trait LeadRepositoryContract
{
    abstract protected function repository(): LeadRepository;

    /**
     * Saves the lead and makes what was saved the only thing the repository knows, as a request
     * that ended and a new one that starts.
     */
    abstract protected function store(Lead $lead): void;

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideStatuses(): iterable
    {
        foreach (LeadStatus::cases() as $status) {
            yield $status->value => [$status];
        }
    }

    #[DataProvider('provideStatuses')]
    public function test_a_lead_in_every_status_comes_back_as_it_was_stored(LeadStatus $status): void
    {
        $lead = LeadBuilder::aLead()->inStatus($status)->build();
        $this->store($lead);

        $found = $this->repository()->get($lead->id);

        self::assertSameLead($lead, $found);
    }

    public function test_a_lead_with_every_optional_value_present_comes_back_whole(): void
    {
        $lead = LeadBuilder::aLead()
            ->withCompany('Example Ltd')
            ->withOwner(LeadMother::OWNER_ID)
            ->withEstimatedValue(new Money(150000, Currency::EUR))
            ->inStatus(LeadStatus::Qualified)
            ->build();
        $this->store($lead);

        $found = $this->repository()->get($lead->id);

        self::assertSame('Example Ltd', $found->companyName?->value);
        self::assertSame(LeadMother::OWNER_ID, $found->ownerId?->value);
        self::assertSame(150000, $found->estimatedValue?->amount);
        self::assertSame(Currency::EUR, $found->estimatedValue->currency);
        self::assertNull($found->disqualificationReason);
    }

    public function test_a_lead_with_every_optional_value_absent_comes_back_with_nulls(): void
    {
        $lead = LeadBuilder::aLead()->withCompany(null)->build();
        $this->store($lead);

        $found = $this->repository()->get($lead->id);

        self::assertNull($found->companyName);
        self::assertNull($found->ownerId);
        self::assertNull($found->estimatedValue);
        self::assertNull($found->disqualificationReason);
    }

    public function test_a_disqualified_lead_keeps_its_reason(): void
    {
        $lead = LeadBuilder::aLead()->withReason("Not now.\nCall back in spring.")->inStatus(LeadStatus::Disqualified)->build();
        $this->store($lead);

        self::assertSame("Not now.\nCall back in spring.", $this->repository()->get($lead->id)->disqualificationReason?->value);
    }

    public function test_the_value_objects_come_back_normalised_and_with_their_own_types(): void
    {
        $lead = LeadBuilder::aLead()->withName(' Zoë ', 'Łukasiewicz-Nowak')->withEmail('Ada.Nowak@Example.COM')->withSource(LeadSource::ColdCall)->build();
        $this->store($lead);

        $found = $this->repository()->get($lead->id);

        self::assertSame('Zoë', $found->name->firstName);
        self::assertSame('Łukasiewicz-Nowak', $found->name->lastName);
        self::assertSame('ada.nowak@example.com', $found->email->value);
        self::assertSame(LeadSource::ColdCall, $found->source);
    }

    public function test_a_lead_that_was_stored_again_after_a_change_has_the_change(): void
    {
        $lead = LeadBuilder::aLead()->inStatus(LeadStatus::New)->build();
        $this->store($lead);
        $loaded = $this->repository()->get($lead->id);
        $loaded->assignOwner(SalesRepId::fromString(LeadMother::OWNER_ID), new FixedClock(LeadMother::ASSIGNED_AT));
        $this->store($loaded);

        $found = $this->repository()->get($lead->id);

        self::assertSame(LeadMother::OWNER_ID, $found->ownerId?->value);
        self::assertSame(LeadMother::ASSIGNED_AT, $found->updatedAt->format('Y-m-d\TH:i:s\Z'));
    }

    public function test_a_lead_nobody_stored_is_not_found(): void
    {
        $this->expectException(LeadNotFound::class);

        $this->repository()->get(LeadId::fromString('0193a1b2-0000-7000-8000-0000000000ff'));
    }

    public function test_a_lead_is_found_by_its_identifier_and_no_other(): void
    {
        $this->store(LeadBuilder::aLead()->withId('0193a1b2-0000-7000-8000-000000000001')->withEmail('one@example.com')->build());
        $this->store(LeadBuilder::aLead()->withId('0193a1b2-0000-7000-8000-000000000002')->withEmail('two@example.com')->build());

        self::assertSame('two@example.com', $this->repository()->get(LeadId::fromString('0193a1b2-0000-7000-8000-000000000002'))->email->value);
    }

    protected static function assertSameLead(Lead $expected, Lead $actual): void
    {
        self::assertTrue($expected->id->equals($actual->id));
        self::assertEquals($expected->name, $actual->name);
        self::assertTrue($expected->email->equals($actual->email));
        self::assertEquals($expected->companyName, $actual->companyName);
        self::assertSame($expected->source, $actual->source);
        self::assertSame($expected->status, $actual->status);
        self::assertEquals($expected->ownerId, $actual->ownerId);
        self::assertEquals($expected->estimatedValue, $actual->estimatedValue);
        self::assertEquals($expected->disqualificationReason, $actual->disqualificationReason);
        self::assertSame($expected->createdAt->getTimestamp(), $actual->createdAt->getTimestamp());
        self::assertSame($expected->updatedAt->getTimestamp(), $actual->updatedAt->getTimestamp());
    }
}
