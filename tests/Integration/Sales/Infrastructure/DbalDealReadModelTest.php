<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use App\Sales\Domain\Deal;
use App\Sales\Infrastructure\Persistence\DoctrineDealRepository;
use App\Sales\Infrastructure\ReadModel\DbalDealReadModel;
use App\Shared\Domain\Currency;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealBuilder;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class DbalDealReadModelTest extends SharedKernelTestCase
{
    use DealListContract;
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    public function test_an_open_deal_is_mapped_field_by_field(): void
    {
        $this->store(DealMother::inDiscovery());

        self::assertEquals(new DealView(
            id: DealMother::ID,
            customerId: DealMother::CUSTOMER_ID,
            leadId: DealMother::LEAD_ID,
            title: 'Example Ltd - initial deal',
            valueAmount: 150000,
            valueCurrency: 'EUR',
            stage: 'discovery',
            ownerId: DealMother::OWNER_ID,
            lossReason: null,
            createdAt: '2026-11-14T14:00:01Z',
            updatedAt: '2026-11-14T14:00:01Z',
            closedAt: null,
        ), $this->readModel()->find(DealMother::ID));
    }

    public function test_a_lost_deal_shows_its_reason_and_the_moment_it_closed(): void
    {
        $this->store(DealMother::lost());

        $view = $this->readModel()->find(DealMother::ID);

        self::assertSame('lost', $view?->stage);
        self::assertSame(DealMother::LOSS_REASON, $view->lossReason);
        self::assertSame(DealMother::CLOSED_AT, $view->closedAt);
        self::assertSame(DealMother::CLOSED_AT, $view->updatedAt);
        self::assertSame(DealMother::OPENED_AT, $view->createdAt);
    }

    public function test_a_won_deal_shows_the_moment_it_closed_and_no_reason(): void
    {
        $this->store(DealMother::won());

        $view = $this->readModel()->find(DealMother::ID);

        self::assertSame('won', $view?->stage);
        self::assertNull($view->lossReason);
        self::assertSame(DealMother::CLOSED_AT, $view->closedAt);
    }

    public function test_a_deal_in_negotiation_is_still_open(): void
    {
        $this->store(DealMother::inNegotiation());

        $view = $this->readModel()->find(DealMother::ID);

        self::assertSame('negotiation', $view?->stage);
        self::assertNull($view->closedAt);
        self::assertSame(DealMother::NEGOTIATION_AT, $view->updatedAt);
    }

    public function test_the_value_is_an_integer_amount_and_a_currency_code(): void
    {
        $this->store(DealBuilder::aDeal()->withValue(9_876_543_210, Currency::PLN)->build());

        $view = $this->readModel()->find(DealMother::ID);

        self::assertSame(9_876_543_210, $view?->valueAmount);
        self::assertSame('PLN', $view->valueCurrency);
    }

    public function test_a_deal_nobody_stored_is_not_found(): void
    {
        $this->store(DealMother::inDiscovery());

        self::assertNull($this->readModel()->find('0193a1b2-0000-7000-8000-0000000000ff'));
    }

    public function test_the_times_of_a_deal_are_in_utc_whatever_the_zone_of_the_session(): void
    {
        $this->connection()->executeStatement("SET TIME ZONE 'Asia/Tokyo'");
        $this->store(DealBuilder::aDeal()->openedAt('2026-11-14T23:30:00+00:00')->build());
        $this->connection()->executeStatement("SET TIME ZONE 'America/Los_Angeles'");

        self::assertSame('2026-11-14T23:30:00Z', $this->readModel()->find(DealMother::ID)?->createdAt);
    }

    protected function list(ListDeals $query): DealList
    {
        return $this->readModel()->list($query);
    }

    protected function found(string $dealId): ?DealView
    {
        return $this->readModel()->find($dealId);
    }

    protected function store(Deal $deal): void
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        new DoctrineDealRepository($manager, $this->connection())->save($deal);
        $manager->flush();
        $manager->clear();
    }

    private function readModel(): DbalDealReadModel
    {
        return new DbalDealReadModel($this->connection());
    }
}
