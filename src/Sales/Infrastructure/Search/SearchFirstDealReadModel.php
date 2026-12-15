<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use App\Sales\Application\Query\DealReadModel;
use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use App\Sales\Infrastructure\ReadModel\DbalDealReadModel;
use Override;
use Psr\Log\LoggerInterface;

final readonly class SearchFirstDealReadModel implements DealReadModel
{
    public function __construct(
        private DbalDealReadModel $database,
        private ElasticsearchDealListing $search,
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function find(string $dealId): ?DealView
    {
        return $this->database->find($dealId);
    }

    #[Override]
    public function list(ListDeals $query): DealList
    {
        try {
            return $this->search->list($query);
        } catch (DealSearchUnavailable|DealPageBeyondSearchWindow $reason) {
            $this->logger->warning('The deals list is read from PostgreSQL instead of the search index.', ['exception' => $reason]);

            return $this->database->list($query);
        }
    }
}
