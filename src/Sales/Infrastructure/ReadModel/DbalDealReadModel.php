<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\ReadModel;

use App\Sales\Application\Query\DealReadModel;
use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use Doctrine\DBAL\Connection;

final readonly class DbalDealReadModel implements DealReadModel
{
    private const string COLUMNS = <<<'SQL'
        id, customer_id, lead_id, title, stage, owner_id, loss_reason,
        (value ->> 'amount')::bigint AS value_amount,
        value ->> 'currency' AS value_currency,
        to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS created_at,
        to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS updated_at,
        to_char(closed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS closed_at
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    #[\Override]
    public function find(string $dealId): ?DealView
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM sales.deal WHERE id = :id',
            ['id' => $dealId],
        );

        return false === $row ? null : $this->view($row);
    }

    #[\Override]
    public function list(ListDeals $query): DealList
    {
        $conditions = [];
        $parameters = [];

        if (null !== $query->stage) {
            $conditions[] = 'stage = :stage';
            $parameters['stage'] = $query->stage;
        }

        if (null !== $query->customerId) {
            $conditions[] = 'customer_id = :customerId';
            $parameters['customerId'] = $query->customerId;
        }

        if (null !== $query->ownerId) {
            $conditions[] = 'owner_id = :ownerId';
            $parameters['ownerId'] = $query->ownerId;
        }

        $where = [] === $conditions ? '' : ' WHERE '.implode(' AND ', $conditions);

        $total = (int) self::string($this->connection->fetchOne('SELECT count(*) FROM sales.deal'.$where, $parameters));

        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM sales.deal'.$where.' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset',
            $parameters + ['limit' => $query->perPage, 'offset' => ($query->page - 1) * $query->perPage],
        );

        return new DealList(array_map($this->view(...), $rows), $query->page, $query->perPage, $total);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function view(array $row): DealView
    {
        return new DealView(
            self::string($row['id']),
            self::string($row['customer_id']),
            self::string($row['lead_id']),
            self::string($row['title']),
            (int) self::string($row['value_amount']),
            self::string($row['value_currency']),
            self::string($row['stage']),
            self::string($row['owner_id']),
            null === $row['loss_reason'] ? null : self::string($row['loss_reason']),
            self::string($row['created_at']),
            self::string($row['updated_at']),
            null === $row['closed_at'] ? null : self::string($row['closed_at']),
        );
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) || \is_int($value) ? (string) $value : throw new \UnexpectedValueException('A column of a deal is not a scalar.');
    }
}
