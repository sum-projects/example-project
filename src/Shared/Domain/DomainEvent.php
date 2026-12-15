<?php declare(strict_types=1);

namespace App\Shared\Domain;

use DateTimeImmutable;

interface DomainEvent
{
    public DateTimeImmutable $occurredAt { get; }
}
