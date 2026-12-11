<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Domain\UniqueLeadEmailSpecification;
use App\Shared\Domain\Email;

/**
 * The specification of the application, until a test makes it miss what another request has just
 * written: two captures that run at the same time both pass the check, and the unique index has
 * to stop the second. Wired in config/services_test.yaml in place of the real one.
 */
final class BlindableUniqueLeadEmailSpecification implements UniqueLeadEmailSpecification
{
    private bool $blind = false;

    public function __construct(private readonly UniqueLeadEmailSpecification $inner)
    {
    }

    /**
     * From now on every address passes the check.
     */
    public function blind(): void
    {
        $this->blind = true;
    }

    #[\Override]
    public function isSatisfiedBy(Email $email): bool
    {
        return $this->blind || $this->inner->isSatisfiedBy($email);
    }
}
