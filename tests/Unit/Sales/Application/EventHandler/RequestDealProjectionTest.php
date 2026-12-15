<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\EventHandler;

use App\Sales\Application\EventHandler\RequestDealProjection;
use App\Sales\Application\Projection\DealProjectionDue;
use App\Sales\Domain\CustomerId;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\DealTitle;
use App\Sales\Domain\Event\DealAdvanced;
use App\Sales\Domain\Event\DealEvent;
use App\Sales\Domain\Event\DealLost;
use App\Sales\Domain\Event\DealOpened;
use App\Sales\Domain\Event\DealValueChanged;
use App\Sales\Domain\Event\DealWon;
use App\Sales\Domain\LeadId;
use App\Sales\Domain\LossReason;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Support\RecordingEventBus;
use App\Tests\Support\Sales\DealMother;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestDealProjectionTest extends TestCase
{
    private const string OTHER_DEAL_ID = '0193a1b2-0000-7000-8000-0000000000d2';

    /**
     * @return iterable<string, array{DealEvent}>
     */
    public static function provideEveryChangeOfADeal(): iterable
    {
        $dealId = DealId::fromString(DealMother::ID);
        $occurredAt = new DateTimeImmutable(DealMother::CLOSED_AT);

        yield 'opened' => [new DealOpened(
            $dealId,
            CustomerId::fromString(DealMother::CUSTOMER_ID),
            LeadId::fromString(DealMother::LEAD_ID),
            new DealTitle(DealMother::TITLE),
            new Money(DealMother::VALUE_AMOUNT, DealMother::VALUE_CURRENCY),
            SalesRepId::fromString(DealMother::OWNER_ID),
            $occurredAt,
        )];
        yield 'advanced' => [new DealAdvanced($dealId, DealStage::Proposal, $occurredAt)];
        yield 'value changed' => [new DealValueChanged($dealId, new Money(200000, DealMother::VALUE_CURRENCY), $occurredAt)];
        yield 'won' => [new DealWon($dealId, $occurredAt)];
        yield 'lost' => [new DealLost($dealId, new LossReason(DealMother::LOSS_REASON), $occurredAt)];
    }

    #[DataProvider('provideEveryChangeOfADeal')]
    public function test_every_change_of_a_deal_requests_one_projection_of_that_deal(DealEvent $change): void
    {
        $events = new RecordingEventBus();

        new RequestDealProjection($events)($change);

        self::assertEquals([new DealProjectionDue(DealMother::ID)], $events->published);
    }

    public function test_the_projection_is_requested_for_the_deal_that_changed(): void
    {
        $events = new RecordingEventBus();

        new RequestDealProjection($events)(new DealWon(DealId::fromString(self::OTHER_DEAL_ID), new DateTimeImmutable(DealMother::CLOSED_AT)));

        self::assertEquals([new DealProjectionDue(self::OTHER_DEAL_ID)], $events->published);
    }
}
