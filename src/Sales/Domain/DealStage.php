<?php declare(strict_types=1);

namespace App\Sales\Domain;

enum DealStage: string
{
    case Discovery = 'discovery';
    case Proposal = 'proposal';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    public function isClosed(): bool
    {
        return match ($this) {
            self::Discovery, self::Proposal, self::Negotiation => false,
            self::Won, self::Lost => true,
        };
    }
}
