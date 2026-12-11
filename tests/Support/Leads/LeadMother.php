<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Domain\CompanyName;
use App\Leads\Domain\CustomerId;
use App\Leads\Domain\DealId;
use App\Leads\Domain\DisqualificationReason;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\LeadStatus;
use App\Leads\Domain\PersonName;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Email;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Support\FixedClock;

/**
 * Leads that reached their status through the operations of the aggregate, one hour per step,
 * and have no unreleased events, like a lead that was loaded.
 */
final readonly class LeadMother
{
    public const string ID = '0193a1b2-0000-7000-8000-000000000001';
    public const string OWNER_ID = '0193a1b2-0000-7000-8000-0000000000a1';
    public const string CUSTOMER_ID = '0193a1b2-0000-7000-8000-0000000000c1';
    public const string DEAL_ID = '0193a1b2-0000-7000-8000-0000000000d1';

    public const string EMAIL = 'ada@example.com';

    public const string CAPTURED_AT = '2026-11-14T10:00:00Z';
    public const string ASSIGNED_AT = '2026-11-14T11:00:00Z';
    public const string CONTACTED_AT = '2026-11-14T12:00:00Z';
    public const string QUALIFIED_AT = '2026-11-14T13:00:00Z';
    public const string CLOSED_AT = '2026-11-14T14:00:00Z';

    /**
     * A new lead that nobody owns yet.
     */
    public static function new(string $id = self::ID, string $email = self::EMAIL): Lead
    {
        $lead = Lead::capture(
            LeadId::fromString($id),
            new PersonName('Ada', 'Nowak'),
            new Email($email),
            new CompanyName('Example Ltd'),
            LeadSource::Website,
            new InMemoryUniqueLeadEmailSpecification(new InMemoryLeadRepository()),
            new FixedClock(self::CAPTURED_AT),
        );

        return self::stored($lead);
    }

    public static function newWithOwner(): Lead
    {
        $lead = self::new();
        $lead->assignOwner(SalesRepId::fromString(self::OWNER_ID), new FixedClock(self::ASSIGNED_AT));

        return self::stored($lead);
    }

    public static function contacted(): Lead
    {
        $lead = self::newWithOwner();
        $lead->markContacted(new FixedClock(self::CONTACTED_AT));

        return self::stored($lead);
    }

    public static function qualified(): Lead
    {
        $lead = self::contacted();
        $lead->qualify(new Money(150000, Currency::EUR), new FixedClock(self::QUALIFIED_AT));

        return self::stored($lead);
    }

    public static function converted(): Lead
    {
        $lead = self::qualified();
        $lead->convert(
            CustomerId::fromString(self::CUSTOMER_ID),
            DealId::fromString(self::DEAL_ID),
            new FixedClock(self::CLOSED_AT),
        );

        return self::stored($lead);
    }

    /**
     * Disqualified straight after the capture, so it never had an owner.
     */
    public static function disqualified(): Lead
    {
        $lead = self::new();
        $lead->disqualify(new DisqualificationReason('No budget this year.'), new FixedClock(self::CLOSED_AT));

        return self::stored($lead);
    }

    public static function inStatus(LeadStatus $status): Lead
    {
        return match ($status) {
            LeadStatus::New => self::new(),
            LeadStatus::Contacted => self::contacted(),
            LeadStatus::Qualified => self::qualified(),
            LeadStatus::Converted => self::converted(),
            LeadStatus::Disqualified => self::disqualified(),
        };
    }

    private static function stored(Lead $lead): Lead
    {
        $lead->releaseEvents();

        return $lead;
    }
}
