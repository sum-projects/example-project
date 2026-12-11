<?php declare(strict_types=1);

namespace App\Tests\Integration\Leads\Infrastructure;

use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadRepository;
use App\Leads\Domain\LeadStatus;
use App\Leads\Infrastructure\Persistence\DoctrineLeadRepository;
use App\Shared\Application\Failure\ConcurrentModification;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Fixture\Persistence\AnotherWriterChangesLeadWhenOwnerIsSentinel;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Leads\LeadBuilder;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineLeadRepositoryTest extends SharedKernelTestCase
{
    use LeadRepositoryContract;
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    protected function repository(): LeadRepository
    {
        return new DoctrineLeadRepository($this->entities());
    }

    protected function store(Lead $lead): void
    {
        $this->repository()->save($lead);
        $this->entities()->flush();
        $this->entities()->clear();
    }

    public function test_saving_a_lead_does_not_write_it_until_the_pipeline_flushes(): void
    {
        $this->repository()->save(LeadBuilder::aLead()->build());

        self::assertSame(0, $this->rows());

        $this->entities()->flush();

        self::assertSame(1, $this->rows());
    }

    public function test_a_lead_that_was_loaded_and_changed_is_not_written_until_the_pipeline_flushes(): void
    {
        $lead = LeadBuilder::aLead()->build();
        $this->store($lead);
        $loaded = $this->repository()->get($lead->id);
        $loaded->assignOwner(SalesRepId::fromString(LeadMother::OWNER_ID), new FixedClock(LeadMother::ASSIGNED_AT));
        $this->repository()->save($loaded);

        self::assertNull($this->connection()->fetchOne('SELECT owner_id FROM leads.lead'));
    }

    public function test_the_version_of_a_lead_advances_with_each_write(): void
    {
        $lead = LeadBuilder::aLead()->build();
        self::assertSame(1, $lead->version);

        $this->repository()->save($lead);
        $this->entities()->flush();
        self::assertSame(1, $lead->version);
        self::assertSame(1, Sql::int($this->connection(), 'SELECT version FROM leads.lead'));

        $lead->assignOwner(SalesRepId::fromString(LeadMother::OWNER_ID), new FixedClock(LeadMother::ASSIGNED_AT));
        $this->entities()->flush();
        self::assertSame(2, $lead->version);
        self::assertSame(2, Sql::int($this->connection(), 'SELECT version FROM leads.lead'));
    }

    public function test_a_flush_that_changes_nothing_leaves_the_version_alone(): void
    {
        $lead = LeadBuilder::aLead()->build();
        $this->store($lead);
        $loaded = $this->repository()->get($lead->id);

        $this->entities()->flush();

        self::assertSame(1, Sql::int($this->connection(), 'SELECT version FROM leads.lead'));
        self::assertSame(1, $loaded->version);
    }

    public function test_a_write_of_a_lead_that_another_request_changed_is_a_concurrent_modification(): void
    {
        $lead = LeadBuilder::aLead()->build();
        $this->store($lead);

        try {
            $this->commands()->dispatch(new AssignLeadOwner($lead->id->value, AnotherWriterChangesLeadWhenOwnerIsSentinel::SENTINEL_OWNER));
            self::fail('The write should have lost the race.');
        } catch (ConcurrentModification $failure) {
            self::assertSame('concurrent-modification', $failure->failureCode);
        }

        self::assertNull($this->connection()->fetchOne('SELECT owner_id FROM leads.lead'));
        // The command is rolled back with the simulated write of the other request, which ran inside it.
        self::assertSame(1, Sql::int($this->connection(), 'SELECT version FROM leads.lead'));
    }

    public function test_a_converted_lead_is_converted_after_it_is_read_again_and_stays_closed(): void
    {
        $lead = LeadBuilder::aLead()->inStatus(LeadStatus::Converted)->build();
        $this->store($lead);

        $found = $this->repository()->get($lead->id);

        self::assertSame(LeadStatus::Converted, $found->status);
        self::assertSame(LeadMother::OWNER_ID, $found->ownerId?->value);
        self::assertSame(150000, $found->estimatedValue?->amount);
        self::assertSame(LeadMother::CLOSED_AT, $found->updatedAt->format('Y-m-d\TH:i:s\Z'));
        $this->expectException(LeadAlreadyClosed::class);
        $found->qualify(new Money(1, Currency::EUR), new FixedClock(LeadMother::CLOSED_AT));
    }

    public function test_the_timestamps_are_kept_to_the_second_and_as_the_same_instant(): void
    {
        $lead = LeadBuilder::aLead()->capturedAt('2026-11-14T10:00:00.987654+00:00')->build();
        $this->store($lead);

        $found = $this->repository()->get($lead->id);

        self::assertSame(1794650400, $found->createdAt->getTimestamp());
        self::assertSame('000000', $found->createdAt->format('u'), 'The fraction of a second is not kept.');
        self::assertSame(1794650400, $found->updatedAt->getTimestamp());
    }

    public function test_the_timestamps_are_stored_in_utc_whatever_the_zone_of_the_clock_and_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $lead = LeadBuilder::aLead()->capturedAt('2026-11-14T10:00:00+02:00')->build();
        $this->store($lead);

        self::assertSame('2026-11-14 08:00:00', $this->connection()->fetchOne("SELECT to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') FROM leads.lead"));
        self::assertSame('2026-11-14T08:00:00Z', $this->repository()->get($lead->id)->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    }

    private function rows(): int
    {
        return Sql::int($this->connection(), 'SELECT COUNT(*) FROM leads.lead');
    }

    private function entities(): EntityManagerInterface
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }
}
