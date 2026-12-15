<?php declare(strict_types=1);

namespace App\Leads\Domain\Event;

use App\Leads\Domain\CompanyName;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\PersonName;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\Email;
use DateTimeImmutable;

final readonly class LeadCaptured implements DomainEvent
{
    public function __construct(
        public LeadId $leadId,
        public PersonName $name,
        public Email $email,
        public ?CompanyName $companyName,
        public LeadSource $source,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
