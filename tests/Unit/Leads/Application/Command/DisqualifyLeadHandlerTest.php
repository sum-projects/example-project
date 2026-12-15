<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Application\Command;

use App\Leads\Application\Command\DisqualifyLeadHandler;
use App\Leads\Contracts\Command\DisqualifyLead;
use App\Leads\Domain\Event\LeadDisqualified;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadStatus;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Leads\InMemoryLeadRepository;
use App\Tests\Support\Leads\LeadMother;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DisqualifyLeadHandlerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string OTHER_LEAD_ID = '0193a1b2-0000-7000-8000-000000000002';

    public function test_the_lead_is_disqualified_and_saved(): void
    {
        $leads = new InMemoryLeadRepository(
            LeadMother::qualified(),
            LeadMother::new(self::OTHER_LEAD_ID, 'eva@example.com'),
        );

        new DisqualifyLeadHandler($leads, new FixedClock(self::NOW))(new DisqualifyLead(LeadMother::ID, 'Chose a competitor.'));

        $lead = $leads->get(LeadId::fromString(LeadMother::ID));
        self::assertSame(LeadStatus::Disqualified, $lead->status);
        self::assertSame('Chose a competitor.', $lead->disqualificationReason?->value);
        self::assertEquals(new DateTimeImmutable(self::NOW), $lead->updatedAt);
        $events = $lead->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(LeadDisqualified::class, $events[0]);
        self::assertEquals(
            LeadMother::new(self::OTHER_LEAD_ID, 'eva@example.com'),
            $leads->get(LeadId::fromString(self::OTHER_LEAD_ID)),
        );
    }

    public function test_an_unknown_lead_is_not_found(): void
    {
        $handler = new DisqualifyLeadHandler(new InMemoryLeadRepository(), new FixedClock(self::NOW));

        $this->expectException(LeadNotFound::class);

        $handler(new DisqualifyLead(LeadMother::ID, 'Chose a competitor.'));
    }
}
