<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Health;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ElasticsearchException;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Elastic\Transport\Exception\NoNodeAvailableException;
use Override;
use Psr\Log\LoggerInterface;

final readonly class ElasticsearchHealthCheck implements HealthCheck
{
    public function __construct(
        private Client $client,
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'elasticsearch';
    }

    #[Override]
    public function isRequired(): bool
    {
        return false;
    }

    #[Override]
    public function check(): HealthStatus
    {
        try {
            $response = $this->client->cluster()->health();
        } catch (ElasticsearchException|NoNodeAvailableException $exception) {
            $this->logger->warning('The Elasticsearch health check failed.', ['exception' => $exception]);

            return HealthStatus::Fail;
        }

        assert($response instanceof Elasticsearch);

        return 'red' === $response->asArray()['status'] ? HealthStatus::Fail : HealthStatus::Ok;
    }
}
