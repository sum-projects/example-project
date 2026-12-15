<?php declare(strict_types=1);

namespace App\Sales\Domain;

use App\Sales\Domain\Event\DealAdvanced;
use App\Sales\Domain\Event\DealLost;
use App\Sales\Domain\Event\DealOpened;
use App\Sales\Domain\Event\DealValueChanged;
use App\Sales\Domain\Event\DealWon;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealAlreadyInNegotiation;
use App\Sales\Domain\Failure\DealCurrencyMismatch;
use App\Sales\Domain\Failure\DealNotInNegotiation;
use App\Sales\Domain\Failure\DealValueNotPositive;
use App\Shared\Domain\AggregateRoot;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use DateTimeImmutable;

final class Deal extends AggregateRoot
{
    public private(set) DealStage $stage = DealStage::Discovery;

    public private(set) ?LossReason $lossReason = null;

    public private(set) DateTimeImmutable $updatedAt;

    public private(set) ?DateTimeImmutable $closedAt = null;

    public private(set) int $version = 1;

    private function __construct(
        public private(set) DealId $id,
        public private(set) CustomerId $customerId,
        public private(set) LeadId $leadId,
        public private(set) DealTitle $title,
        public private(set) Money $value,
        public private(set) SalesRepId $ownerId,
        public private(set) DateTimeImmutable $createdAt,
    ) {
        $this->updatedAt = $createdAt;
    }

    public static function openFromLead(
        DealId $id,
        CustomerId $customerId,
        LeadId $leadId,
        DealTitle $title,
        Money $value,
        SalesRepId $ownerId,
        Clock $clock,
    ): self {
        self::guardPositive($value);

        $now = $clock->now();
        $deal = new self($id, $customerId, $leadId, $title, $value, $ownerId, $now);
        $deal->record(new DealOpened($id, $customerId, $leadId, $title, $value, $ownerId, $now));

        return $deal;
    }

    public function advance(Clock $clock): void
    {
        $this->guardOpen();

        $reached = match ($this->stage) {
            DealStage::Discovery => DealStage::Proposal,
            DealStage::Proposal => DealStage::Negotiation,
            default => throw DealAlreadyInNegotiation::becauseOnlyWonOrLostFromThere(),
        };

        $now = $clock->now();
        $this->stage = $reached;
        $this->updatedAt = $now;
        $this->record(new DealAdvanced($this->id, $reached, $now));
    }

    public function changeValue(Money $value, Clock $clock): void
    {
        $this->guardOpen();
        self::guardPositive($value);

        if ($value->currency !== $this->value->currency) {
            throw DealCurrencyMismatch::becauseDealIsIn($this->value->currency, $value->currency);
        }

        if ($value->equals($this->value)) {
            return;
        }

        $now = $clock->now();
        $this->value = $value;
        $this->updatedAt = $now;
        $this->record(new DealValueChanged($this->id, $value, $now));
    }

    public function win(Clock $clock): void
    {
        $this->guardOpen();

        if (DealStage::Negotiation !== $this->stage) {
            throw DealNotInNegotiation::becauseInStage($this->stage);
        }

        $now = $clock->now();
        $this->close(DealStage::Won, $now);
        $this->record(new DealWon($this->id, $now));
    }

    public function lose(LossReason $reason, Clock $clock): void
    {
        $this->guardOpen();

        $now = $clock->now();
        $this->close(DealStage::Lost, $now);
        $this->lossReason = $reason;
        $this->record(new DealLost($this->id, $reason, $now));
    }

    private function close(DealStage $closedStage, DateTimeImmutable $now): void
    {
        $this->stage = $closedStage;
        $this->updatedAt = $now;
        $this->closedAt = $now;
    }

    private function guardOpen(): void
    {
        if ($this->stage->isClosed()) {
            throw DealAlreadyClosed::becauseInStage($this->stage);
        }
    }

    private static function guardPositive(Money $value): void
    {
        if (!$value->isPositive()) {
            throw DealValueNotPositive::becauseZeroOrLess();
        }
    }
}
