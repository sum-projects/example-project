<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Elasticsearch;

use App\Shared\Infrastructure\Elasticsearch\ElasticsearchClientFactory;
use App\Shared\Infrastructure\Telemetry\HttpClient\TracingHttpClientFactory;
use App\Tests\Support\Elasticsearch\ScriptedHttpClient;
use App\Tests\Support\Tls\BackingServices;
use Elastic\Elasticsearch\Client;
use Elastic\Transport\Exception\NoNodeAvailableException;
use InvalidArgumentException;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class ElasticsearchClientFactoryTest extends TestCase
{
    public function test_a_request_that_fails_on_the_network_is_sent_once_and_not_retried(): void
    {
        $http = new ScriptedHttpClient(['refused']);
        $client = $this->clientOver($http);

        try {
            $client->info();
            self::fail('The request should have failed.');
        } catch (NoNodeAvailableException) {
        }

        self::assertSame(1, $http->requestsSent);
    }

    public function test_the_request_after_a_network_failure_reaches_the_cluster_again(): void
    {
        $http = new ScriptedHttpClient(['refused', ScriptedHttpClient::healthy()]);
        $client = $this->clientOver($http);
        try {
            $client->info();
        } catch (NoNodeAvailableException) {
        }

        $client->info();

        self::assertSame(2, $http->requestsSent);
    }

    public function test_a_client_without_a_certificate_authority_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ElasticsearchClientFactory(new TracingHttpClientFactory(new NoopTracerProvider()->getTracer('tests')))->create('https://elasticsearch.invalid:9200', '', 1.0);
    }

    private function clientOver(ScriptedHttpClient $http): Client
    {
        $client = new ElasticsearchClientFactory(new TracingHttpClientFactory(new NoopTracerProvider()->getTracer('tests')))->create('https://elasticsearch.invalid:9200', BackingServices::authorityFile(), 1.0);
        $transport = $client->getTransport();
        new ReflectionProperty($transport, 'client')->setValue($transport, $http);

        return $client;
    }
}
