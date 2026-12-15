<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Application\Command;

use App\Leads\Application\Command\MarkLeadContactedHandler;
use App\Leads\Contracts\Command\MarkLeadContacted;
use App\Leads\Domain\Event\LeadContacted;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadStatus;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Leads\InMemoryLeadRepository;
use App\Tests\Support\Leads\LeadMother;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class MarkLeadContactedHandlerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string OTHER_LEAD_ID = '0193a1b2-0000-7000-8000-000000000002';

    public function test_the_lead_is_marked_contacted_and_saved(): void
    {
        $leads = new InMemoryLeadRepository(
            LeadMother::newWithOwner(),
            LeadMother::new(self::OTHER_LEAD_ID, 'eva@example.com'),
        );

        new MarkLeadContactedHandler($leads, new FixedClock(self::NOW))(new MarkLeadContacted(LeadMother::ID));

        $lead = $leads->get(LeadId::fromString(LeadMother::ID));
        self::assertSame(LeadStatus::Contacted, $lead->status);
        self::assertEquals(new DateTimeImmutable(self::NOW), $lead->updatedAt);
        $events = $lead->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(LeadContacted::class, $events[0]);
        self::assertEquals(
            LeadMother::new(self::OTHER_LEAD_ID, 'eva@example.com'),
            $leads->get(LeadId::fromString(self::OTHER_LEAD_ID)),
        );
    }

    public function test_an_unknown_lead_is_not_found(): void
    {
        $handler = new MarkLeadContactedHandler(new InMemoryLeadRepository(), new FixedClock(self::NOW));

        $this->expectException(LeadNotFound::class);

        $handler(new MarkLeadContacted(LeadMother::ID));
    }
}
