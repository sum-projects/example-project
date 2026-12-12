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

final class DealBuilder
{
    private string $id = DealMother::ID;
    private string $customerId = DealMother::CUSTOMER_ID;
    private string $leadId = DealMother::LEAD_ID;
    private string $ownerId = DealMother::OWNER_ID;
    private string $title = DealMother::TITLE;
    private int $valueAmount = DealMother::VALUE_AMOUNT;
    private Currency $valueCurrency = DealMother::VALUE_CURRENCY;
    private DealStage $stage = DealStage::Discovery;
    private string $openedAt = DealMother::OPENED_AT;

    private function __construct()
    {
    }

    public static function aDeal(): self
    {
        return new self();
    }

    public function withId(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function withCustomerId(string $customerId): self
    {
        $this->customerId = $customerId;

        return $this;
    }

    public function withLeadId(string $leadId): self
    {
        $this->leadId = $leadId;

        return $this;
    }

    public function withOwnerId(string $ownerId): self
    {
        $this->ownerId = $ownerId;

        return $this;
    }

    public function withTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function withValue(int $amount, Currency $currency): self
    {
        $this->valueAmount = $amount;
        $this->valueCurrency = $currency;

        return $this;
    }

    public function inStage(DealStage $stage): self
    {
        $this->stage = $stage;

        return $this;
    }

    public function openedAt(string $openedAt): self
    {
        $this->openedAt = $openedAt;

        return $this;
    }

    public function build(): Deal
    {
        $deal = Deal::openFromLead(
            DealId::fromString($this->id),
            CustomerId::fromString($this->customerId),
            LeadId::fromString($this->leadId),
            new DealTitle($this->title),
            new Money($this->valueAmount, $this->valueCurrency),
            SalesRepId::fromString($this->ownerId),
            new FixedClock($this->openedAt),
        );

        $this->moveTo($deal);
        $deal->releaseEvents();

        return $deal;
    }

    private function moveTo(Deal $deal): void
    {
        if (DealStage::Discovery === $this->stage) {
            return;
        }

        if (DealStage::Lost === $this->stage) {
            $deal->lose(new LossReason(DealMother::LOSS_REASON), new FixedClock(DealMother::CLOSED_AT));

            return;
        }

        $deal->advance(new FixedClock(DealMother::PROPOSAL_AT));
        if (DealStage::Proposal === $this->stage) {
            return;
        }

        $deal->advance(new FixedClock(DealMother::NEGOTIATION_AT));
        if (DealStage::Won === $this->stage) {
            $deal->win(new FixedClock(DealMother::CLOSED_AT));
        }
    }
}
