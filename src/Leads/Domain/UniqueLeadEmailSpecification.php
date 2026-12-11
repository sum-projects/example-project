<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Shared\Domain\Email;

interface UniqueLeadEmailSpecification
{
    public function isSatisfiedBy(Email $email): bool;
}
