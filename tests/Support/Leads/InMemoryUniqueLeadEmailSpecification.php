<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Domain\Lead;
use App\Leads\Domain\UniqueLeadEmailSpecification;
use App\Shared\Domain\Email;
use Override;

final readonly class InMemoryUniqueLeadEmailSpecification implements UniqueLeadEmailSpecification
{
    public function __construct(private InMemoryLeadRepository $leads)
    {
    }

    #[Override]
    public function isSatisfiedBy(Email $email): bool
    {
        return !array_any(
            $this->leads->all(),
            static fn (Lead $lead): bool => !$lead->status->isTerminal() && $lead->email->equals($email),
        );
    }
}
