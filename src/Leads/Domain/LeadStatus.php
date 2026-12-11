<?php declare(strict_types=1);

namespace App\Leads\Domain;

enum LeadStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Qualified = 'qualified';
    case Converted = 'converted';
    case Disqualified = 'disqualified';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::New, self::Contacted, self::Qualified => false,
            self::Converted, self::Disqualified => true,
        };
    }
}
