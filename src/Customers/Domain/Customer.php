<?php declare(strict_types=1);

namespace App\Customers\Domain;

use App\Customers\Domain\Event\CustomerArchived;
use App\Customers\Domain\Event\CustomerRegistered;
use App\Customers\Domain\Failure\CustomerAlreadyArchived;
use App\Shared\Domain\AggregateRoot;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Email;
use DateTimeImmutable;

final class Customer extends AggregateRoot
{
    public private(set) CustomerStatus $status = CustomerStatus::Active;

    public private(set) DateTimeImmutable $updatedAt;

    public private(set) int $version = 1;

    private function __construct(
        public private(set) CustomerId $id,
        public private(set) PersonName $name,
        public private(set) Email $email,
        public private(set) ?CompanyName $companyName,
        public private(set) LeadId $leadId,
        public private(set) DateTimeImmutable $createdAt,
    ) {
        $this->updatedAt = $createdAt;
    }

    public static function registerFromLead(
        CustomerId $id,
        LeadId $leadId,
        PersonName $name,
        Email $email,
        ?CompanyName $companyName,
        Clock $clock,
    ): self {
        $now = $clock->now();
        $customer = new self($id, $name, $email, $companyName, $leadId, $now);
        $customer->record(new CustomerRegistered($id, $leadId, $name, $email, $companyName, $now));

        return $customer;
    }

    public function archive(Clock $clock): void
    {
        if (CustomerStatus::Archived === $this->status) {
            throw CustomerAlreadyArchived::becauseArchivedBefore();
        }

        $now = $clock->now();
        $this->status = CustomerStatus::Archived;
        $this->updatedAt = $now;
        $this->record(new CustomerArchived($this->id, $now));
    }
}
