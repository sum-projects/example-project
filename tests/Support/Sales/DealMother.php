<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Domain\CustomerId;
use App\Sales\Domain\Deal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\DealTitle;
use App\Sales\Domain\LeadId;
use App\Sales\Domain\LossReason;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Support\FixedClock;

final readonly class DealMother
{
    public const string ID = '0193a1b2-0000-7000-8000-0000000000d1';
    public const string CUSTOMER_ID = '0193a1b2-0000-7000-8000-0000000000c1';
    public const string LEAD_ID = '0193a1b2-0000-7000-8000-000000000001';
    public const string OWNER_ID = '0193a1b2-0000-7000-8000-0000000000a1';

    public const string TITLE = 'Example Ltd - initial deal';
    public const int VALUE_AMOUNT = 150000;
    public const Currency VALUE_CURRENCY = Currency::EUR;
    public const string LOSS_REASON = 'The customer chose another supplier.';

    public const string OPENED_AT = '2026-11-14T14:00:01Z';
    public const string PROPOSAL_AT = '2026-11-15T10:00:00Z';
    public const string NEGOTIATION_AT = '2026-11-16T10:00:00Z';
    public const string CLOSED_AT = '2026-11-17T10:00:00Z';

    public static function inDiscovery(string $id = self::ID): Deal
    {
        $deal = Deal::openFromLead(
            DealId::fromString($id),
            CustomerId::fromString(self::CUSTOMER_ID),
            LeadId::fromString(self::LEAD_ID),
            new DealTitle(self::TITLE),
            new Money(self::VALUE_AMOUNT, self::VALUE_CURRENCY),
            SalesRepId::fromString(self::OWNER_ID),
            new FixedClock(self::OPENED_AT),
        );

        return self::stored($deal);
    }

    public static function inProposal(string $id = self::ID): Deal
    {
        $deal = self::inDiscovery($id);
        $deal->advance(new FixedClock(self::PROPOSAL_AT));

        return self::stored($deal);
    }

    public static function inNegotiation(string $id = self::ID): Deal
    {
        $deal = self::inProposal($id);
        $deal->advance(new FixedClock(self::NEGOTIATION_AT));

        return self::stored($deal);
    }

    public static function won(string $id = self::ID): Deal
    {
        $deal = self::inNegotiation($id);
        $deal->win(new FixedClock(self::CLOSED_AT));

        return self::stored($deal);
    }

    public static function lost(string $id = self::ID): Deal
    {
        $deal = self::inProposal($id);
        $deal->lose(new LossReason(self::LOSS_REASON), new FixedClock(self::CLOSED_AT));

        return self::stored($deal);
    }

    public static function inStage(DealStage $stage, string $id = self::ID): Deal
    {
        return match ($stage) {
            DealStage::Discovery => self::inDiscovery($id),
            DealStage::Proposal => self::inProposal($id),
            DealStage::Negotiation => self::inNegotiation($id),
            DealStage::Won => self::won($id),
            DealStage::Lost => self::lost($id),
        };
    }

    private static function stored(Deal $deal): Deal
    {
        $deal->releaseEvents();

        return $deal;
    }
}
