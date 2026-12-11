<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;

/**
 * Keeps and hands out copies, as a database does: a change that was not saved is not there
 * when the lead is read again.
 */
final class InMemoryLeadRepository implements LeadRepository
{
    /** @var array<string, Lead> */
    private array $leads = [];

    public function __construct(Lead ...$leads)
    {
        array_walk($leads, $this->save(...));
    }

    #[\Override]
    public function get(LeadId $id): Lead
    {
        return clone ($this->leads[$id->value] ?? throw LeadNotFound::withId($id));
    }

    #[\Override]
    public function save(Lead $lead): void
    {
        $this->leads[$lead->id->value] = clone $lead;
    }

    /**
     * @return list<Lead>
     */
    public function all(): array
    {
        return array_values(array_map(static fn (Lead $lead): Lead => clone $lead, $this->leads));
    }
}
