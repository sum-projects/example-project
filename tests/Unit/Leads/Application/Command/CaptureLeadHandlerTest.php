<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Application\Command;

use App\Leads\Application\Command\CaptureLeadHandler;
use App\Leads\Contracts\Command\CaptureLead;
use App\Leads\Domain\Event\LeadCaptured;
use App\Leads\Domain\Failure\LeadEmailAlreadyTaken;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\LeadStatus;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Leads\InMemoryLeadRepository;
use App\Tests\Support\Leads\InMemoryUniqueLeadEmailSpecification;
use App\Tests\Support\Leads\LeadMother;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CaptureLeadHandlerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string NEW_ID = '0193a1b2-0000-7000-8000-000000000002';

    public function test_the_lead_is_captured_and_saved(): void
    {
        $leads = new InMemoryLeadRepository();

        self::handle($leads, new CaptureLead(self::NEW_ID, ' Ada', 'Nowak ', 'Ada@Example.com', 'Example Ltd', 'cold_call'));

        $lead = $leads->get(LeadId::fromString(self::NEW_ID));
        self::assertSame(self::NEW_ID, $lead->id->value);
        self::assertSame('Ada', $lead->name->firstName);
        self::assertSame('Nowak', $lead->name->lastName);
        self::assertSame('ada@example.com', $lead->email->value);
        self::assertSame('Example Ltd', $lead->companyName?->value);
        self::assertSame(LeadSource::ColdCall, $lead->source);
        self::assertSame(LeadStatus::New, $lead->status);
        self::assertEquals(new DateTimeImmutable(self::NOW), $lead->createdAt);
        $events = $lead->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(LeadCaptured::class, $events[0]);
    }

    public function test_the_company_is_optional(): void
    {
        $leads = new InMemoryLeadRepository();

        self::handle($leads, new CaptureLead(self::NEW_ID, 'Ada', 'Nowak', 'ada@example.com', null, 'website'));

        self::assertNull($leads->get(LeadId::fromString(self::NEW_ID))->companyName);
    }

    public function test_nothing_is_saved_when_the_email_is_taken(): void
    {
        $leads = new InMemoryLeadRepository(LeadMother::new());

        try {
            self::handle($leads, new CaptureLead(self::NEW_ID, 'Ada', 'Nowak', 'ADA@example.com', null, 'website'));
        } catch (LeadEmailAlreadyTaken) {
            self::assertCount(1, $leads->all());

            return;
        }

        self::fail('The lead was captured.');
    }

    private static function handle(InMemoryLeadRepository $leads, CaptureLead $command): void
    {
        new CaptureLeadHandler(
            $leads,
            new InMemoryUniqueLeadEmailSpecification($leads),
            new FixedClock(self::NOW),
        )($command);
    }
}
