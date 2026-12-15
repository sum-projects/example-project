<?php declare(strict_types=1);

namespace App\Customers\Domain\Event;

use App\Customers\Domain\CustomerId;
use App\Shared\Domain\DomainEvent;
use DateTimeImmutable;

final readonly class CustomerArchived implements DomainEvent
{
    public function __construct(
        public CustomerId $customerId,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
