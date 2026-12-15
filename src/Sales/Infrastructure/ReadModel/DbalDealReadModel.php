<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\ReadModel;

use App\Sales\Application\Query\DealReadModel;
use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use Doctrine\DBAL\Connection;
use Override;

final readonly class DbalDealReadModel implements DealReadModel
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function find(string $dealId): ?DealView
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.DealColumns::SELECT.' FROM sales.deal WHERE id = :id',
            ['id' => $dealId],
        );

        return false === $row ? null : $this->view($row);
    }

    #[Override]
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

        $total = (int) DealColumns::text($this->connection->fetchOne('SELECT count(*) FROM sales.deal'.$where, $parameters));

        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.DealColumns::SELECT.' FROM sales.deal'.$where.' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset',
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
            DealColumns::text($row['id']),
            DealColumns::text($row['customer_id']),
            DealColumns::text($row['lead_id']),
            DealColumns::text($row['title']),
            (int) DealColumns::text($row['value_amount']),
            DealColumns::text($row['value_currency']),
            DealColumns::text($row['stage']),
            DealColumns::text($row['owner_id']),
            null === $row['loss_reason'] ? null : DealColumns::text($row['loss_reason']),
            DealColumns::text($row['created_at']),
            DealColumns::text($row['updated_at']),
            null === $row['closed_at'] ? null : DealColumns::text($row['closed_at']),
        );
    }
}
