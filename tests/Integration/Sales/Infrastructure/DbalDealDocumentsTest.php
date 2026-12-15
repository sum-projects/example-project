<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Domain\Deal;
use App\Sales\Infrastructure\Persistence\DoctrineDealRepository;
use App\Sales\Infrastructure\ReadModel\DbalDealDocuments;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealBuilder;
use App\Tests\Support\Sales\DealDocumentMother;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\SharedKernelTestCase;
use Closure;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

final class DbalDealDocumentsTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    public function test_an_open_deal_is_read_as_a_document_with_its_version(): void
    {
        $this->store(DealMother::inDiscovery());

        self::assertEquals(DealDocumentMother::inDiscovery(), $this->documents()->find(DealMother::ID));
    }

    public function test_a_lost_deal_is_read_with_its_reason_and_the_moment_it_closed(): void
    {
        $this->store(DealMother::lost());

        $document = $this->documents()->find(DealMother::ID);

        self::assertSame('lost', $document?->stage);
        self::assertSame(DealMother::LOSS_REASON, $document->lossReason);
        self::assertSame(DealMother::CLOSED_AT, $document->closedAt);
        self::assertSame(DealMother::CLOSED_AT, $document->updatedAt);
    }

    public function test_a_deal_nobody_stored_is_no_document(): void
    {
        $this->store(DealMother::inDiscovery());

        self::assertNull($this->documents()->find('0193a1b2-0000-7000-8000-0000000000ff'));
    }

    public function test_the_version_of_the_document_rises_with_each_change_of_the_deal(): void
    {
        $deal = DealBuilder::aDeal()->build();
        $this->store($deal);
        self::assertSame(1, $this->documents()->find(DealMother::ID)?->version);

        $this->change(static fn (Deal $stored) => $stored->advance(new FixedClock(DealMother::PROPOSAL_AT)));
        self::assertSame(2, $this->documents()->find(DealMother::ID)?->version);

        $this->change(static fn (Deal $stored) => $stored->advance(new FixedClock(DealMother::NEGOTIATION_AT)));
        self::assertSame(3, $this->documents()->find(DealMother::ID)?->version);
    }

    public function test_the_times_of_a_document_are_in_utc_whatever_the_zone_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $this->store(DealBuilder::aDeal()->openedAt('2026-11-14T23:30:00+00:00')->build());

        self::assertSame('2026-11-14T23:30:00Z', $this->documents()->find(DealMother::ID)?->createdAt);
    }

    public function test_without_deals_there_are_no_documents(): void
    {
        self::assertSame([], iterator_to_array($this->documents()->all(), false));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideNumbersOfDealsAroundTheChunk(): iterable
    {
        yield 'one deal' => [1];
        yield 'one deal short of a chunk' => [499];
        yield 'exactly one chunk' => [500];
        yield 'one deal more than a chunk' => [501];
        yield 'exactly two chunks' => [1000];
        yield 'one deal more than two chunks' => [1001];
    }

    #[DataProvider('provideNumbersOfDealsAroundTheChunk')]
    public function test_every_deal_is_read_once_in_the_order_of_its_identifier_across_the_chunks(int $deals): void
    {
        $this->insertDeals($deals);

        $ids = array_map(static fn (DealDocument $document): string => $document->id, iterator_to_array($this->documents()->all(), false));

        self::assertCount($deals, $ids);
        self::assertSame($ids, array_values(array_unique($ids)), 'No deal is read twice.');
        $sorted = $ids;
        sort($sorted);
        self::assertSame($sorted, $ids);
    }

    public function test_the_documents_of_all_the_deals_carry_the_stage_of_each(): void
    {
        $this->store(DealMother::inDiscovery('0193a1b2-0000-7000-8000-0000000000d1'));
        $this->store(DealMother::lost('0193a1b2-0000-7000-8000-0000000000d2'));

        $documents = iterator_to_array($this->documents()->all(), false);

        self::assertSame(['discovery', 'lost'], array_map(static fn (DealDocument $document): string => $document->stage, $documents));
    }

    private function insertDeals(int $count): void
    {
        $this->connection()->executeStatement(<<<'SQL'
            INSERT INTO sales.deal (id, customer_id, lead_id, title, value, stage, owner_id, created_at, updated_at, version)
            SELECT
                ('0193a1b2-0000-7000-8000-' || lpad(to_hex(n), 12, '0'))::uuid,
                '0193a1b2-0000-7000-8000-0000000000c1', '0193a1b2-0000-7000-8000-000000000001',
                'Deal ' || n, '{"amount": 100, "currency": "EUR"}', 'discovery',
                '0193a1b2-0000-7000-8000-0000000000a1', now(), now(), 1
            FROM generate_series(1, :count) AS n
            SQL, ['count' => $count]);
    }

    /**
     * @param Closure(Deal): mixed $change
     */
    private function change(Closure $change): void
    {
        $manager = $this->entities();
        $deal = new DoctrineDealRepository($manager, $this->connection())->get(DealMother::inDiscovery()->id);
        $change($deal);
        $manager->flush();
        $manager->clear();
    }

    private function store(Deal $deal): void
    {
        $manager = $this->entities();
        new DoctrineDealRepository($manager, $this->connection())->save($deal);
        $manager->flush();
        $manager->clear();
    }

    private function entities(): EntityManagerInterface
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }

    private function documents(): DbalDealDocuments
    {
        return new DbalDealDocuments($this->connection());
    }
}
