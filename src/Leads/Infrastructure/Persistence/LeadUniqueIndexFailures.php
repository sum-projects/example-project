<?php declare(strict_types=1);

namespace App\Leads\Infrastructure\Persistence;

use App\Leads\Domain\Failure\LeadEmailAlreadyTaken;
use App\Shared\Infrastructure\Bus\UniqueIndexFailures;
use Override;

final readonly class LeadUniqueIndexFailures implements UniqueIndexFailures
{
    #[Override]
    public function failures(): array
    {
        return [
            'lead_active_email_uniq' => LeadEmailAlreadyTaken::byAnotherLead(...),
        ];
    }
}
