<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Application\Command;

use App\Leads\Application\Command\QualifyLeadHandler;
use App\Leads\Contracts\Command\QualifyLead;
use App\Leads\Domain\Event\LeadQualified;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadStatus;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\UnknownCurrency;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Leads\InMemoryLeadRepository;
use App\Tests\Support\Leads\LeadMother;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class QualifyLeadHandlerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string OTHER_LEAD_ID = '0193a1b2-0000-7000-8000-000000000002';

    public function test_the_lead_is_qualified_and_saved(): void
    {
        $leads = new InMemoryLeadRepository(
            LeadMother::contacted(),
            LeadMother::new(self::OTHER_LEAD_ID, 'eva@example.com'),
        );

        new QualifyLeadHandler($leads, new FixedClock(self::NOW))(new QualifyLead(LeadMother::ID, 250000, 'PLN'));

        $lead = $leads->get(LeadId::fromString(LeadMother::ID));
        self::assertSame(LeadStatus::Qualified, $lead->status);
        self::assertSame(250000, $lead->estimatedValue?->amount);
        self::assertSame(Currency::PLN, $lead->estimatedValue->currency);
        self::assertEquals(new DateTimeImmutable(self::NOW), $lead->updatedAt);
        $events = $lead->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(LeadQualified::class, $events[0]);
        self::assertEquals(
            LeadMother::new(self::OTHER_LEAD_ID, 'eva@example.com'),
            $leads->get(LeadId::fromString(self::OTHER_LEAD_ID)),
        );
    }

    public function test_an_unknown_lead_is_not_found(): void
    {
        $handler = new QualifyLeadHandler(new InMemoryLeadRepository(), new FixedClock(self::NOW));

        $this->expectException(LeadNotFound::class);

        $handler(new QualifyLead(LeadMother::ID, 250000, 'PLN'));
    }

    public function test_a_currency_nobody_pays_with_is_refused(): void
    {
        $handler = new QualifyLeadHandler(new InMemoryLeadRepository(LeadMother::contacted()), new FixedClock(self::NOW));

        $this->expectException(UnknownCurrency::class);

        $handler(new QualifyLead(LeadMother::ID, 250000, 'XXX'));
    }
}
