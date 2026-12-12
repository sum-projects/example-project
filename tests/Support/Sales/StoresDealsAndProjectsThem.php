<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Application\Projection\DealDocuments;
use App\Sales\Application\Projection\DealSearchIndex;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Domain\Deal;
use App\Sales\Infrastructure\Persistence\DoctrineDealRepository;
use App\Sales\Infrastructure\ReadModel\DbalDealReadModel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Elastic\Elasticsearch\Client;

trait StoresDealsAndProjectsThem
{
    abstract protected function connection(): Connection;

    abstract protected function managers(): ManagerRegistry;

    abstract protected function service(string $id): object;

    abstract protected function refreshTheDealsIndex(): void;

    abstract protected static function answer(mixed $response): array;

    protected function storeInPostgres(Deal $deal): void
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        new DoctrineDealRepository($manager, $this->connection())->save($deal);
        $manager->flush();
        $manager->clear();
    }

    protected function projectIntoTheIndex(string $dealId): void
    {
        $documents = $this->service('tests.dbal_deal_documents');
        self::assertInstanceOf(DealDocuments::class, $documents);
        $index = $this->service('tests.elasticsearch_deal_search_index');
        self::assertInstanceOf(DealSearchIndex::class, $index);

        $document = $documents->find($dealId);
        self::assertNotNull($document, 'The deal is stored in PostgreSQL.');
        $index->put($document);
        $this->refreshTheDealsIndex();
    }

    protected function foundInPostgres(string $dealId): ?DealView
    {
        return new DbalDealReadModel($this->connection())->find($dealId);
    }

    protected function fillTheIndexWithDealsOfNoOne(int $count): void
    {
        $client = $this->service('tests.elasticsearch_maintenance_client');
        self::assertInstanceOf(Client::class, $client);

        foreach (array_chunk(range(1, $count), 2500) as $numbers) {
            $body = [];
            foreach ($numbers as $number) {
                $id = \sprintf('0193a1b2-0000-7000-8000-%012x', 0xF00000 + $number);
                $body[] = ['index' => ['_index' => DealsIndex::ALIAS, '_id' => $id]];
                $body[] = [
                    'id' => $id, 'customerId' => $id, 'leadId' => $id, 'title' => 'Filler', 'valueAmount' => 1, 'valueCurrency' => 'EUR',
                    'stage' => 'discovery', 'ownerId' => $id, 'lossReason' => null,
                    'createdAt' => '2026-11-14T10:00:00Z', 'updatedAt' => '2026-11-14T10:00:00Z', 'closedAt' => null,
                ];
            }

            $result = self::answer($client->bulk(['body' => $body]));
            self::assertFalse($result['errors'], 'The filler documents are accepted.');
        }

        $this->refreshTheDealsIndex();
    }
}
