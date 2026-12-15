<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Domain\UniqueLeadEmailSpecification;
use App\Shared\Domain\Email;
use Override;

final class BlindableUniqueLeadEmailSpecification implements UniqueLeadEmailSpecification
{
    private bool $blind = false;

    public function __construct(private readonly UniqueLeadEmailSpecification $inner)
    {
    }

    public function blind(): void
    {
        $this->blind = true;
    }

    #[Override]
    public function isSatisfiedBy(Email $email): bool
    {
        return $this->blind || $this->inner->isSatisfiedBy($email);
    }
}
