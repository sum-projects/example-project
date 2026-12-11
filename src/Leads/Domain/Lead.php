<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Leads\Domain\Event\LeadCaptured;
use App\Leads\Domain\Event\LeadContacted;
use App\Leads\Domain\Event\LeadConverted;
use App\Leads\Domain\Event\LeadDisqualified;
use App\Leads\Domain\Event\LeadOwnerAssigned;
use App\Leads\Domain\Event\LeadQualified;
use App\Leads\Domain\Failure\EstimatedValueNotPositive;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadEmailAlreadyTaken;
use App\Leads\Domain\Failure\LeadHasNoOwner;
use App\Leads\Domain\Failure\LeadNotContacted;
use App\Leads\Domain\Failure\LeadNotNew;
use App\Leads\Domain\Failure\LeadNotQualified;
use App\Shared\Domain\AggregateRoot;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Email;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;

/*
 * When an operation breaks several rules at once, the first in this order is reported:
 * the lead is closed, its status is wrong, it has no owner, the value is wrong.
 */
final class Lead extends AggregateRoot
{
    public private(set) LeadStatus $status = LeadStatus::New;

    public private(set) ?SalesRepId $ownerId = null;

    public private(set) ?Money $estimatedValue = null;

    public private(set) ?DisqualificationReason $disqualificationReason = null;

    public private(set) \DateTimeImmutable $updatedAt;

    // The optimistic lock. Persistence advances it, never the aggregate.
    public private(set) int $version = 1;

    private function __construct(
        public private(set) LeadId $id,
        public private(set) PersonName $name,
        public private(set) Email $email,
        public private(set) ?CompanyName $companyName,
        public private(set) LeadSource $source,
        public private(set) \DateTimeImmutable $createdAt,
    ) {
        $this->updatedAt = $createdAt;
    }

    public static function capture(
        LeadId $id,
        PersonName $name,
        Email $email,
        ?CompanyName $companyName,
        LeadSource $source,
        UniqueLeadEmailSpecification $uniqueEmail,
        Clock $clock,
    ): self {
        if (!$uniqueEmail->isSatisfiedBy($email)) {
            throw LeadEmailAlreadyTaken::byAnotherLead();
        }

        $now = $clock->now();
        $lead = new self($id, $name, $email, $companyName, $source, $now);
        $lead->record(new LeadCaptured($id, $name, $email, $companyName, $source, $now));

        return $lead;
    }

    public function assignOwner(SalesRepId $ownerId, Clock $clock): void
    {
        $this->guardNotClosed();

        if (true === $this->ownerId?->equals($ownerId)) {
            return;
        }

        $now = $clock->now();
        $this->ownerId = $ownerId;
        $this->updatedAt = $now;
        $this->record(new LeadOwnerAssigned($this->id, $ownerId, $now));
    }

    public function markContacted(Clock $clock): void
    {
        $this->guardNotClosed();

        if (LeadStatus::New !== $this->status) {
            throw LeadNotNew::becauseInStatus($this->status);
        }

        if (null === $this->ownerId) {
            throw LeadHasNoOwner::becauseNoneAssigned();
        }

        $now = $clock->now();
        $this->status = LeadStatus::Contacted;
        $this->updatedAt = $now;
        $this->record(new LeadContacted($this->id, $now));
    }

    public function qualify(Money $estimatedValue, Clock $clock): void
    {
        $this->guardNotClosed();

        if (LeadStatus::Contacted !== $this->status) {
            throw LeadNotContacted::becauseInStatus($this->status);
        }

        if (!$estimatedValue->isPositive()) {
            throw EstimatedValueNotPositive::becauseZeroOrLess();
        }

        $now = $clock->now();
        $this->status = LeadStatus::Qualified;
        $this->estimatedValue = $estimatedValue;
        $this->updatedAt = $now;
        $this->record(new LeadQualified($this->id, $estimatedValue, $now));
    }

    public function disqualify(DisqualificationReason $reason, Clock $clock): void
    {
        $this->guardNotClosed();

        $now = $clock->now();
        $this->status = LeadStatus::Disqualified;
        $this->disqualificationReason = $reason;
        $this->updatedAt = $now;
        $this->record(new LeadDisqualified($this->id, $reason, $now));
    }

    /**
     * The identifiers are those of the customer and the deal that will be created from this lead.
     * Only the event carries them: the customer and the deal know the lead they came from.
     */
    public function convert(CustomerId $customerId, DealId $dealId, Clock $clock): void
    {
        $this->guardNotClosed();

        if (LeadStatus::Qualified !== $this->status) {
            throw LeadNotQualified::becauseInStatus($this->status);
        }

        // The way to this status leads through an owner and an estimated value, and neither is ever taken away.
        \assert(null !== $this->ownerId);
        \assert(null !== $this->estimatedValue);

        $now = $clock->now();
        $this->status = LeadStatus::Converted;
        $this->updatedAt = $now;
        $this->record(new LeadConverted(
            $this->id,
            $customerId,
            $dealId,
            $this->name,
            $this->email,
            $this->companyName,
            $this->ownerId,
            $this->estimatedValue,
            $now,
        ));
    }

    private function guardNotClosed(): void
    {
        if ($this->status->isTerminal()) {
            throw LeadAlreadyClosed::becauseInStatus($this->status);
        }
    }
}
