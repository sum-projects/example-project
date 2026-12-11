<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Domain\CompanyName;
use App\Leads\Domain\CustomerId;
use App\Leads\Domain\DealId;
use App\Leads\Domain\DisqualificationReason;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\LeadStatus;
use App\Leads\Domain\PersonName;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Email;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Support\FixedClock;
use Symfony\Component\Uid\Uuid;

/**
 * A lead in any status with any of its optional values, made through the operations of the
 * aggregate, one hour per step from the time of the capture. It has no unreleased events, like a
 * lead that was loaded.
 */
final class LeadBuilder
{
    private string $id;
    private string $email = LeadMother::EMAIL;
    private string $firstName = 'Ada';
    private string $lastName = 'Nowak';
    private ?string $companyName = 'Example Ltd';
    private LeadSource $source = LeadSource::Website;
    private LeadStatus $status = LeadStatus::New;
    private ?string $ownerId = null;
    private Money $estimatedValue;
    private string $reason = 'No budget this year.';
    private string $capturedAt = LeadMother::CAPTURED_AT;

    private function __construct()
    {
        $this->id = Uuid::v7()->toRfc4122();
        $this->estimatedValue = new Money(150000, Currency::EUR);
    }

    public static function aLead(): self
    {
        return new self();
    }

    public function withId(string $id): self
    {
        $copy = clone $this;
        $copy->id = $id;

        return $copy;
    }

    public function withEmail(string $email): self
    {
        $copy = clone $this;
        $copy->email = $email;

        return $copy;
    }

    public function withName(string $firstName, string $lastName): self
    {
        $copy = clone $this;
        $copy->firstName = $firstName;
        $copy->lastName = $lastName;

        return $copy;
    }

    public function withCompany(?string $companyName): self
    {
        $copy = clone $this;
        $copy->companyName = $companyName;

        return $copy;
    }

    public function withSource(LeadSource $source): self
    {
        $copy = clone $this;
        $copy->source = $source;

        return $copy;
    }

    public function withOwner(string $ownerId): self
    {
        $copy = clone $this;
        $copy->ownerId = $ownerId;

        return $copy;
    }

    public function withEstimatedValue(Money $estimatedValue): self
    {
        $copy = clone $this;
        $copy->estimatedValue = $estimatedValue;

        return $copy;
    }

    public function withReason(string $reason): self
    {
        $copy = clone $this;
        $copy->reason = $reason;

        return $copy;
    }

    public function capturedAt(string $capturedAt): self
    {
        $copy = clone $this;
        $copy->capturedAt = $capturedAt;

        return $copy;
    }

    public function inStatus(LeadStatus $status): self
    {
        $copy = clone $this;
        $copy->status = $status;

        return $copy;
    }

    public function build(): Lead
    {
        $at = new \DateTimeImmutable($this->capturedAt);
        $step = static fn (int $hours): FixedClock => new FixedClock($at->modify(\sprintf('+%d hours', $hours))->format(\DATE_ATOM));

        $lead = Lead::capture(
            LeadId::fromString($this->id),
            new PersonName($this->firstName, $this->lastName),
            new Email($this->email),
            null === $this->companyName ? null : new CompanyName($this->companyName),
            $this->source,
            new InMemoryUniqueLeadEmailSpecification(new InMemoryLeadRepository()),
            new FixedClock($this->capturedAt),
        );

        // The way to a status leads through an owner; a lead that is disqualified straight away may have none.
        $needsOwner = \in_array($this->status, [LeadStatus::Contacted, LeadStatus::Qualified, LeadStatus::Converted], true);
        $ownerId = $this->ownerId ?? ($needsOwner ? LeadMother::OWNER_ID : null);
        if (null !== $ownerId) {
            $lead->assignOwner(SalesRepId::fromString($ownerId), $step(1));
        }

        if (\in_array($this->status, [LeadStatus::Contacted, LeadStatus::Qualified, LeadStatus::Converted], true)) {
            $lead->markContacted($step(2));
        }

        if (\in_array($this->status, [LeadStatus::Qualified, LeadStatus::Converted], true)) {
            $lead->qualify($this->estimatedValue, $step(3));
        }

        if (LeadStatus::Converted === $this->status) {
            $lead->convert(CustomerId::fromString(LeadMother::CUSTOMER_ID), DealId::fromString(LeadMother::DEAL_ID), $step(4));
        }

        if (LeadStatus::Disqualified === $this->status) {
            $lead->disqualify(new DisqualificationReason($this->reason), $step(4));
        }

        $lead->releaseEvents();

        return $lead;
    }
}
