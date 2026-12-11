<?php declare(strict_types=1);

namespace App\Leads\Infrastructure\ReadModel;

use App\Leads\Application\Query\LeadReadModel;
use App\Leads\Contracts\Query\LeadList;
use App\Leads\Contracts\Query\LeadView;
use App\Leads\Contracts\Query\ListLeads;
use Doctrine\DBAL\Connection;

final readonly class DbalLeadReadModel implements LeadReadModel
{
    // UTC whatever the time zone of the session; the column keeps an instant.
    private const string COLUMNS = <<<'SQL'
        id, first_name, last_name, email, company_name, source, status, owner_id,
        (estimated_value ->> 'amount')::bigint AS estimated_value_amount,
        estimated_value ->> 'currency' AS estimated_value_currency,
        disqualification_reason,
        to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS created_at,
        to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS updated_at
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    #[\Override]
    public function find(string $leadId): ?LeadView
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM leads.lead WHERE id = :id',
            ['id' => $leadId],
        );

        return false === $row ? null : $this->view($row);
    }

    #[\Override]
    public function list(ListLeads $query): LeadList
    {
        $conditions = [];
        $parameters = [];

        if (null !== $query->status) {
            $conditions[] = 'status = :status';
            $parameters['status'] = $query->status;
        }

        if (null !== $query->ownerId) {
            // The identifier may be upper case; the column is a uuid.
            $conditions[] = 'owner_id = CAST(:ownerId AS uuid)';
            $parameters['ownerId'] = $query->ownerId;
        }

        if (null !== $query->source) {
            $conditions[] = 'source = :source';
            $parameters['source'] = $query->source;
        }

        $where = [] === $conditions ? '' : ' WHERE '.implode(' AND ', $conditions);

        $total = (int) self::string($this->connection->fetchOne('SELECT count(*) FROM leads.lead'.$where, $parameters));

        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM leads.lead'.$where.' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset',
            $parameters + ['limit' => $query->perPage, 'offset' => ($query->page - 1) * $query->perPage],
        );

        return new LeadList(array_map($this->view(...), $rows), $query->page, $query->perPage, $total);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function view(array $row): LeadView
    {
        return new LeadView(
            self::string($row['id']),
            self::string($row['first_name']),
            self::string($row['last_name']),
            self::string($row['email']),
            null === $row['company_name'] ? null : self::string($row['company_name']),
            self::string($row['source']),
            self::string($row['status']),
            null === $row['owner_id'] ? null : self::string($row['owner_id']),
            null === $row['estimated_value_amount'] ? null : (int) self::string($row['estimated_value_amount']),
            null === $row['estimated_value_currency'] ? null : self::string($row['estimated_value_currency']),
            null === $row['disqualification_reason'] ? null : self::string($row['disqualification_reason']),
            self::string($row['created_at']),
            self::string($row['updated_at']),
        );
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) || \is_int($value) ? (string) $value : throw new \UnexpectedValueException('A column of a lead is not a scalar.');
    }
}
