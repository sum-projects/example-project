<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Application\Command;

use App\Leads\Application\Command\ConvertLeadHandler;
use App\Leads\Contracts\Command\ConvertLead;
use App\Leads\Domain\Event\LeadConverted;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadStatus;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Leads\InMemoryLeadRepository;
use App\Tests\Support\Leads\LeadMother;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ConvertLeadHandlerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string OTHER_LEAD_ID = '0193a1b2-0000-7000-8000-000000000002';

    public function test_the_lead_is_converted_and_saved(): void
    {
        $leads = new InMemoryLeadRepository(
            LeadMother::qualified(),
            LeadMother::new(self::OTHER_LEAD_ID, 'eva@example.com'),
        );

        new ConvertLeadHandler($leads, new FixedClock(self::NOW))(new ConvertLead(LeadMother::ID, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));

        $lead = $leads->get(LeadId::fromString(LeadMother::ID));
        self::assertSame(LeadStatus::Converted, $lead->status);
        self::assertEquals(new DateTimeImmutable(self::NOW), $lead->updatedAt);
        $events = $lead->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(LeadConverted::class, $events[0]);
        self::assertSame(LeadMother::CUSTOMER_ID, $events[0]->customerId->value);
        self::assertSame(LeadMother::DEAL_ID, $events[0]->dealId->value);
        self::assertEquals(
            LeadMother::new(self::OTHER_LEAD_ID, 'eva@example.com'),
            $leads->get(LeadId::fromString(self::OTHER_LEAD_ID)),
        );
    }

    public function test_an_unknown_lead_is_not_found(): void
    {
        $handler = new ConvertLeadHandler(new InMemoryLeadRepository(), new FixedClock(self::NOW));

        $this->expectException(LeadNotFound::class);

        $handler(new ConvertLead(LeadMother::ID, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));
    }
}
