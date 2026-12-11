<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Application\Query\LeadReadModel;
use App\Leads\Contracts\Query\LeadList;
use App\Leads\Contracts\Query\LeadView;
use App\Leads\Contracts\Query\ListLeads;

final readonly class InMemoryLeadReadModel implements LeadReadModel
{
    /** @var list<LeadView> */
    private array $views;

    /**
     * @param LeadView ...$views from the newest to the oldest
     */
    public function __construct(LeadView ...$views)
    {
        $this->views = array_values($views);
    }

    #[\Override]
    public function find(string $leadId): ?LeadView
    {
        return array_find($this->views, static fn (LeadView $view): bool => $view->id === $leadId);
    }

    #[\Override]
    public function list(ListLeads $query): LeadList
    {
        $matching = array_values(array_filter(
            $this->views,
            static fn (LeadView $view): bool => \in_array($query->status, [null, $view->status], true)
                && \in_array($query->ownerId, [null, $view->ownerId], true)
                && \in_array($query->source, [null, $view->source], true),
        ));

        return new LeadList(
            \array_slice($matching, ($query->page - 1) * $query->perPage, $query->perPage),
            $query->page,
            $query->perPage,
            \count($matching),
        );
    }
}
