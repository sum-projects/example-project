<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Elasticsearch;

use App\Shared\Infrastructure\Telemetry\HttpClient\TracingHttpClientFactory;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

final readonly class ElasticsearchClientFactory
{
    // Elasticsearch is optional, so a request that is not answered is not worth waiting for.
    private const float TIMEOUT_SECONDS = 1.0;

    public function __construct(private TracingHttpClientFactory $tracing)
    {
    }

    public function create(string $url): Client
    {
        $psr17 = new Psr17Factory();
        $httpClient = $this->tracing->decorate(new Psr18Client(
            HttpClient::create(['timeout' => self::TIMEOUT_SECONDS, 'max_duration' => self::TIMEOUT_SECONDS]),
            $psr17,
            $psr17,
        ));

        return ClientBuilder::create()
            ->setHosts([$url])
            ->setHttpClient($httpClient)
            ->build();
    }
}
