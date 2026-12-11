<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Leads\Domain\Failure\UnknownLeadSource;

enum LeadSource: string
{
    case Website = 'website';
    case Referral = 'referral';
    case Event = 'event';
    case ColdCall = 'cold_call';
    case Other = 'other';

    public static function fromName(string $name): self
    {
        return self::tryFrom($name) ?? throw UnknownLeadSource::becauseNotListed();
    }
}
