<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Leads\Contracts\Command\CaptureLead;
use App\Leads\Contracts\Command\ConvertLead;
use App\Leads\Contracts\Command\DisqualifyLead;
use App\Leads\Contracts\Command\MarkLeadContacted;
use App\Leads\Contracts\Command\QualifyLead;
use App\Leads\Contracts\Query\GetLead;
use App\Leads\Contracts\Query\LeadView;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;

/**
 * Leads that got to a status through the commands of the contract on the buses, and what a test
 * asks of the database about them.
 */
trait LeadsThroughTheBus
{
    abstract protected function commands(): CommandBus;

    abstract protected function queries(): QueryBus;

    abstract protected function connection(): Connection;

    abstract protected function uuid(): string;

    protected function captured(?string $id = null, string $email = LeadMother::EMAIL): string
    {
        $id ??= $this->uuid();
        $this->commands()->dispatch(new CaptureLead($id, 'Ada', 'Nowak', $email, 'Example Ltd', 'website'));

        return $id;
    }

    /**
     * A lead that got to the status through the commands of the contract.
     */
    protected function leadInStatus(LeadStatus $status, string $email = LeadMother::EMAIL): string
    {
        $id = $this->captured(email: $email);

        if (LeadStatus::Disqualified === $status) {
            $this->commands()->dispatch(new DisqualifyLead($id, 'No budget this year.'));

            return $id;
        }

        if (LeadStatus::New !== $status) {
            $this->commands()->dispatch(new AssignLeadOwner($id, LeadMother::OWNER_ID));
            $this->commands()->dispatch(new MarkLeadContacted($id));
        }

        if (\in_array($status, [LeadStatus::Qualified, LeadStatus::Converted], true)) {
            $this->commands()->dispatch(new QualifyLead($id, 150000, 'EUR'));
        }

        if (LeadStatus::Converted === $status) {
            $this->commands()->dispatch(new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID));
        }

        return $id;
    }

    protected function view(string $id): LeadView
    {
        return $this->queries()->ask(new GetLead($id), LeadView::class);
    }

    protected function leadCount(): int
    {
        return Sql::int($this->connection(), 'SELECT COUNT(*) FROM leads.lead');
    }

    protected function outboxCount(): int
    {
        return Sql::int($this->connection(), 'SELECT COUNT(*) FROM shared.outbox');
    }
}
