<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Domain\Deal;
use App\Sales\Domain\DealRepository;
use App\Sales\Infrastructure\Persistence\DoctrineDealRepository;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealBuilder;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;

final class DoctrineDealRepositoryTest extends SharedKernelTestCase
{
    use DealRepositoryContract;
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    protected function repository(): DealRepository
    {
        return new DoctrineDealRepository($this->entities(), $this->connection());
    }

    protected function store(Deal $deal): void
    {
        $this->repository()->save($deal);
        $this->entities()->flush();
        $this->entities()->clear();
    }

    public function test_saving_a_deal_does_not_write_it_until_the_pipeline_flushes(): void
    {
        $this->repository()->save(DealBuilder::aDeal()->build());

        self::assertSame(0, $this->rows());

        $this->entities()->flush();

        self::assertSame(1, $this->rows());
    }

    public function test_the_version_of_a_deal_advances_with_each_write(): void
    {
        $deal = DealBuilder::aDeal()->build();
        self::assertSame(1, $deal->version);

        $this->repository()->save($deal);
        $this->entities()->flush();
        self::assertSame(1, Sql::int($this->connection(), 'SELECT version FROM sales.deal'));

        $deal->advance(new FixedClock(DealMother::PROPOSAL_AT));
        $this->entities()->flush();
        self::assertSame(2, $deal->version);
        self::assertSame(2, Sql::int($this->connection(), 'SELECT version FROM sales.deal'));
    }

    public function test_a_flush_that_changes_nothing_leaves_the_version_alone(): void
    {
        $this->store(DealBuilder::aDeal()->build());
        $loaded = $this->repository()->get(DealMother::inDiscovery()->id);

        $this->entities()->flush();

        self::assertSame(1, Sql::int($this->connection(), 'SELECT version FROM sales.deal'));
        self::assertSame(1, $loaded->version);
    }

    public function test_a_write_of_a_deal_that_another_request_changed_is_refused_and_leaves_the_other_change(): void
    {
        $this->store(DealBuilder::aDeal()->build());
        $loaded = $this->repository()->get(DealMother::inDiscovery()->id);
        $this->connection()->executeStatement('UPDATE sales.deal SET version = version + 1');
        $loaded->advance(new FixedClock(DealMother::PROPOSAL_AT));

        try {
            $this->entities()->flush();
            self::fail('The write should have lost the race.');
        } catch (OptimisticLockException) {
        }

        self::assertSame('discovery', Sql::string($this->connection(), 'SELECT stage FROM sales.deal'));
        self::assertSame(2, Sql::int($this->connection(), 'SELECT version FROM sales.deal'));
    }

    public function test_the_timestamps_are_kept_to_the_second_and_as_the_same_instant(): void
    {
        $this->store(DealBuilder::aDeal()->openedAt('2026-11-14T10:00:00.987654+00:00')->build());

        $found = $this->repository()->get(DealMother::inDiscovery()->id);

        self::assertSame(1794650400, $found->createdAt->getTimestamp());
        self::assertSame('000000', $found->createdAt->format('u'), 'The fraction of a second is not kept.');
        self::assertSame(1794650400, $found->updatedAt->getTimestamp());
    }

    public function test_the_timestamps_are_stored_in_utc_whatever_the_zone_of_the_clock_and_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $this->store(DealBuilder::aDeal()->openedAt('2026-11-14T10:00:00+02:00')->build());

        self::assertSame('2026-11-14 08:00:00', $this->connection()->fetchOne("SELECT to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') FROM sales.deal"));
    }

    private function rows(): int
    {
        return Sql::int($this->connection(), 'SELECT COUNT(*) FROM sales.deal');
    }

    private function entities(): EntityManagerInterface
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }
}
