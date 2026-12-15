<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\ReadModel;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Application\Projection\DealDocuments;
use Doctrine\DBAL\Connection;
use Override;

final readonly class DbalDealDocuments implements DealDocuments
{
    private const int CHUNK = 500;

    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function find(string $dealId): ?DealDocument
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.DealColumns::SELECT.', version FROM sales.deal WHERE id = :id',
            ['id' => $dealId],
        );

        return false === $row ? null : $this->document($row);
    }

    #[Override]
    public function all(): iterable
    {
        $lastId = null;

        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT '.DealColumns::SELECT.', version FROM sales.deal'.(null === $lastId ? '' : ' WHERE id > :lastId').' ORDER BY id LIMIT :limit',
                (null === $lastId ? [] : ['lastId' => $lastId]) + ['limit' => self::CHUNK],
            );

            foreach ($rows as $row) {
                yield $this->document($row);
            }

            $lastId = [] === $rows ? null : DealColumns::text(array_last($rows)['id']);
        } while (self::CHUNK === \count($rows));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function document(array $row): DealDocument
    {
        return new DealDocument(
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
            (int) DealColumns::text($row['version']),
        );
    }
}
