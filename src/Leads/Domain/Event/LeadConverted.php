<?php declare(strict_types=1);

namespace App\Leads\Domain\Event;

use App\Leads\Domain\CompanyName;
use App\Leads\Domain\CustomerId;
use App\Leads\Domain\DealId;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\PersonName;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\Email;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use DateTimeImmutable;

final readonly class LeadConverted implements DomainEvent
{
    public function __construct(
        public LeadId $leadId,
        public CustomerId $customerId,
        public DealId $dealId,
        public PersonName $name,
        public Email $email,
        public ?CompanyName $companyName,
        public SalesRepId $ownerId,
        public Money $estimatedValue,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
