<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Shared\Domain\Email;

interface UniqueLeadEmailSpecification
{
    /**
     * Whether no lead in a non-terminal status has the email address.
     */
    public function isSatisfiedBy(Email $email): bool;
}
