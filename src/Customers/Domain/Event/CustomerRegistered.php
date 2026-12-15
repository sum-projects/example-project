<?php declare(strict_types=1);

namespace App\Customers\Domain\Event;

use App\Customers\Domain\CompanyName;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\LeadId;
use App\Customers\Domain\PersonName;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\Email;
use DateTimeImmutable;

final readonly class CustomerRegistered implements DomainEvent
{
    public function __construct(
        public CustomerId $customerId,
        public LeadId $leadId,
        public PersonName $name,
        public Email $email,
        public ?CompanyName $companyName,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
