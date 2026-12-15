<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\EventHandler;

use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Sales\Application\Command\OpenDealFromLead;
use App\Sales\Application\Command\OpenDealFromLeadHandler;
use App\Sales\Application\EventHandler\OpenDealOnLeadConverted;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Event\DealOpened;
use App\Shared\Application\CommandBus;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RecordingCommandBus;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\InMemoryDealRepository;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\TestCase;

final class OpenDealOnLeadConvertedTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string LATER = '2026-11-16T09:30:00Z';

    public function test_the_conversion_dispatches_exactly_one_opening_of_the_deal(): void
    {
        $commands = new RecordingCommandBus();

        new OpenDealOnLeadConverted($commands)(self::conversion('Example Ltd'));

        self::assertEquals(
            [new OpenDealFromLead(
                dealId: DealMother::ID,
                customerId: DealMother::CUSTOMER_ID,
                leadId: DealMother::LEAD_ID,
                companyName: 'Example Ltd',
                firstName: 'Ada',
                lastName: 'Nowak',
                ownerId: DealMother::OWNER_ID,
                valueAmount: 150000,
                valueCurrency: 'EUR',
            )],
            $commands->dispatched,
        );
    }

    public function test_a_lead_without_a_company_opens_a_deal_without_one(): void
    {
        $commands = new RecordingCommandBus();

        new OpenDealOnLeadConverted($commands)(self::conversion(null));

        self::assertCount(1, $commands->dispatched);
        self::assertInstanceOf(OpenDealFromLead::class, $commands->dispatched[0]);
        self::assertNull($commands->dispatched[0]->companyName);
        self::assertSame('Ada', $commands->dispatched[0]->firstName);
        self::assertSame('Nowak', $commands->dispatched[0]->lastName);
    }

    public function test_the_same_conversion_handled_twice_opens_one_deal(): void
    {
        $deals = new InMemoryDealRepository();
        $handler = new OpenDealOnLeadConverted(self::busOpeningInto($deals, self::NOW));

        $handler(self::conversion('Example Ltd'));
        new OpenDealOnLeadConverted(self::busOpeningInto($deals, self::LATER))(self::conversion('Example Ltd'));

        self::assertCount(1, $deals->all());
        $deal = $deals->get(DealId::fromString(DealMother::ID));
        self::assertEquals(new DateTimeImmutable(self::NOW), $deal->createdAt);
        $events = $deal->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(DealOpened::class, $events[0]);
    }

    public function test_a_conversion_handled_again_after_advancing_leaves_the_deal_as_it_is(): void
    {
        $deals = new InMemoryDealRepository(DealMother::inProposal());

        new OpenDealOnLeadConverted(self::busOpeningInto($deals, self::NOW))(self::conversion('Example Ltd'));

        self::assertEquals([DealMother::inProposal()], $deals->all());
        self::assertSame(DealStage::Proposal, $deals->get(DealId::fromString(DealMother::ID))->stage);
    }

    private static function busOpeningInto(InMemoryDealRepository $deals, string $now): CommandBus
    {
        $open = new OpenDealFromLeadHandler($deals, new FixedClock($now));

        return new readonly class($open) implements CommandBus {
            public function __construct(private OpenDealFromLeadHandler $open)
            {
            }

            #[Override]
            public function dispatch(object $command): void
            {
                \assert($command instanceof OpenDealFromLead);
                ($this->open)($command);
            }
        };
    }

    private static function conversion(?string $companyName): LeadConvertedV1
    {
        return new LeadConvertedV1(
            leadId: DealMother::LEAD_ID,
            customerId: DealMother::CUSTOMER_ID,
            dealId: DealMother::ID,
            firstName: 'Ada',
            lastName: 'Nowak',
            email: 'ada@example.com',
            companyName: $companyName,
            ownerId: DealMother::OWNER_ID,
            estimatedValueAmount: 150000,
            estimatedValueCurrency: 'EUR',
            occurredAt: '2026-11-14T14:00:00Z',
        );
    }
}
