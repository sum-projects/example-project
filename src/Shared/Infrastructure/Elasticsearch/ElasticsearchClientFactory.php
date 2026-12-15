<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Elasticsearch;

use App\Shared\Infrastructure\Telemetry\HttpClient\TracingHttpClientFactory;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Elastic\Transport\NodePool\Selector\RoundRobin;
use Elastic\Transport\NodePool\SimpleNodePool;
use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use SensitiveParameter;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

final readonly class ElasticsearchClientFactory
{
    public function __construct(private TracingHttpClientFactory $tracing)
    {
    }

    public function create(#[SensitiveParameter] string $url, string $caFile, float $timeoutSeconds): Client
    {
        if ('' === $caFile) {
            throw new InvalidArgumentException('ELASTICSEARCH_CA_FILE must name the certificate authority the cluster is verified against.');
        }

        $psr17 = new Psr17Factory();
        $httpClient = $this->tracing->decorate(new Psr18Client(
            HttpClient::create(['timeout' => $timeoutSeconds, 'max_duration' => $timeoutSeconds, 'cafile' => $caFile]),
            $psr17,
            $psr17,
        ));

        $client = ClientBuilder::create()
            ->setHosts([$url])
            ->setHttpClient($httpClient)
            ->setNodePool(new SimpleNodePool(new RoundRobin(), new AlwaysResurrect()))
            ->build();
        $client->getTransport()->setRetries(0);

        return $client;
    }
}
