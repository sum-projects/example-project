<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Application\EventHandler;

use App\Leads\Application\EventHandler\PublishLeadConverted;
use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Leads\Domain\CompanyName;
use App\Leads\Domain\CustomerId;
use App\Leads\Domain\DealId;
use App\Leads\Domain\Event\LeadConverted;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\PersonName;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Email;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\RecordingEventBus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PublishLeadConvertedTest extends TestCase
{
    public function test_every_property_of_the_conversion_is_published(): void
    {
        $published = self::publish(self::converted(new CompanyName('Example Ltd'), new DateTimeImmutable('2026-11-14T14:00:00Z')));

        self::assertEquals(
            new LeadConvertedV1(
                leadId: LeadMother::ID,
                customerId: LeadMother::CUSTOMER_ID,
                dealId: LeadMother::DEAL_ID,
                firstName: 'Ada',
                lastName: 'Nowak',
                email: 'ada@example.com',
                companyName: 'Example Ltd',
                ownerId: LeadMother::OWNER_ID,
                estimatedValueAmount: 150000,
                estimatedValueCurrency: 'PLN',
                occurredAt: '2026-11-14T14:00:00Z',
            ),
            $published,
        );
    }

    public function test_a_lead_without_a_company_is_published_with_a_null_company(): void
    {
        $published = self::publish(self::converted(null, new DateTimeImmutable('2026-11-14T14:00:00Z')));

        self::assertNull($published->companyName);
    }

    public function test_the_time_is_published_in_utc_to_the_second_with_the_suffix_z(): void
    {
        $published = self::publish(self::converted(null, new DateTimeImmutable('2026-11-14T15:30:45.987654+02:00')));

        self::assertSame('2026-11-14T13:30:45Z', $published->occurredAt);
    }

    private static function publish(LeadConverted $event): LeadConvertedV1
    {
        $events = new RecordingEventBus();

        new PublishLeadConverted($events)($event);

        self::assertCount(1, $events->published);
        self::assertInstanceOf(LeadConvertedV1::class, $events->published[0]);

        return $events->published[0];
    }

    private static function converted(?CompanyName $companyName, DateTimeImmutable $occurredAt): LeadConverted
    {
        return new LeadConverted(
            LeadId::fromString(LeadMother::ID),
            CustomerId::fromString(LeadMother::CUSTOMER_ID),
            DealId::fromString(LeadMother::DEAL_ID),
            new PersonName('Ada', 'Nowak'),
            new Email('ada@example.com'),
            $companyName,
            SalesRepId::fromString(LeadMother::OWNER_ID),
            new Money(150000, Currency::PLN),
            $occurredAt,
        );
    }
}
