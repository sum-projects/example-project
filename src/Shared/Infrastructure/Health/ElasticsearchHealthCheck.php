<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Health;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ElasticsearchException;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Elastic\Transport\Exception\NoNodeAvailableException;
use Psr\Log\LoggerInterface;

final readonly class ElasticsearchHealthCheck implements HealthCheck
{
    public function __construct(
        private Client $client,
        private LoggerInterface $logger,
    ) {
    }

    #[\Override]
    public function name(): string
    {
        return 'elasticsearch';
    }

    #[\Override]
    public function isRequired(): bool
    {
        return false;
    }

    #[\Override]
    public function check(): HealthStatus
    {
        // The time the request may take is limited by the HTTP client the factory builds.
        try {
            $response = $this->client->cluster()->health();
        } catch (ElasticsearchException|NoNodeAvailableException $exception) {
            $this->logger->warning('The Elasticsearch health check failed.', ['exception' => $exception]);

            return HealthStatus::Fail;
        }

        // The client is synchronous, so the answer is never a promise.
        assert($response instanceof Elasticsearch);

        // Yellow is normal for a single node: its replicas have nowhere to go.
        return 'red' === $response->asArray()['status'] ? HealthStatus::Fail : HealthStatus::Ok;
    }
}
