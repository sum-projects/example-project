<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Leads\Domain\Failure\LeadNotFound;

interface LeadRepository
{
    /**
     * @throws LeadNotFound
     */
    public function get(LeadId $id): Lead;

    public function save(Lead $lead): void;
}
