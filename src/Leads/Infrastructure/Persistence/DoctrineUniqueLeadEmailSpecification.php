<?php declare(strict_types=1);

namespace App\Leads\Infrastructure\Persistence;

use App\Leads\Domain\LeadStatus;
use App\Leads\Domain\UniqueLeadEmailSpecification;
use App\Shared\Domain\Email;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The check that the domain makes for its own clarity; the partial unique index
 * (lead_active_email_uniq) is the guard (ADR 0020).
 */
final readonly class DoctrineUniqueLeadEmailSpecification implements UniqueLeadEmailSpecification
{
    public function __construct(private Connection $connection)
    {
    }

    #[\Override]
    public function isSatisfiedBy(Email $email): bool
    {
        $terminal = array_map(
            static fn (LeadStatus $status): string => $status->value,
            array_filter(LeadStatus::cases(), static fn (LeadStatus $status): bool => $status->isTerminal()),
        );

        return false === $this->connection->fetchOne(
            'SELECT 1 FROM leads.lead WHERE email = :email AND status NOT IN (:terminal) LIMIT 1',
            ['email' => $email->value, 'terminal' => array_values($terminal)],
            ['terminal' => ArrayParameterType::STRING],
        );
    }
}
