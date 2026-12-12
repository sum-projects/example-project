<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Health;

use App\Shared\Infrastructure\Elasticsearch\ElasticsearchClientFactory;
use App\Shared\Infrastructure\Health\ElasticsearchHealthCheck;
use App\Shared\Infrastructure\Health\HealthStatus;
use App\Shared\Infrastructure\Telemetry\HttpClient\TracingHttpClientFactory;
use App\Tests\Support\Logging\ReadsApplicationLogs;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\SilentServer;
use App\Tests\Support\StubHttpClient;
use App\Tests\Support\Tls\BackingServices;
use App\Tests\Support\Tls\ThrowawayAuthority;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Elastic\Transport\Exception\NoNodeAvailableException;
use Nyholm\Psr7\Response;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ElasticsearchHealthCheckTest extends KernelTestCase
{
    use ReadsApplicationLogs;

    private const string SECRET = 'a-password-that-must-not-leak';

    public function test_elasticsearch_is_healthy_when_the_cluster_answers(): void
    {
        $client = self::getContainer()->get(Client::class);

        $check = new ElasticsearchHealthCheck($client, new RecordingLogger());

        self::assertSame(HealthStatus::Ok, $check->check());
    }

    public function test_elasticsearch_is_unhealthy_when_nothing_listens_on_its_port(): void
    {
        $check = new ElasticsearchHealthCheck($this->clientFor('http://127.0.0.1:1'), new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_elasticsearch_is_unhealthy_and_the_check_gives_up_quickly_when_it_never_answers(): void
    {
        $server = SilentServer::listen();
        $check = new ElasticsearchHealthCheck(
            $this->clientFor('http://127.0.0.1:'.$server->port()),
            new RecordingLogger(),
        );

        $start = hrtime(true);
        $status = $check->check();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame(HealthStatus::Fail, $status);
        self::assertLessThan(2.5, $seconds);
    }

    public function test_a_failed_elasticsearch_check_is_logged_with_its_cause(): void
    {
        $logger = new RecordingLogger();

        new ElasticsearchHealthCheck($this->clientFor('http://127.0.0.1:1'), $logger)->check();

        self::assertCount(1, $logger->records);
        self::assertSame(LogLevel::WARNING, $logger->records[0]['level']);
        self::assertInstanceOf(NoNodeAvailableException::class, $logger->records[0]['context']['exception'] ?? null);
    }

    #[DataProvider('clusterStatuses')]
    public function test_the_cluster_status_decides_the_result(string $clusterStatus, HealthStatus $expected): void
    {
        $response = new Response(
            200,
            ['Content-Type' => 'application/json', 'X-Elastic-Product' => 'Elasticsearch'],
            json_encode(['cluster_name' => 'stub', 'status' => $clusterStatus], \JSON_THROW_ON_ERROR),
        );
        $client = ClientBuilder::create()
            ->setHosts(['http://elasticsearch.invalid:9200'])
            ->setHttpClient(new StubHttpClient($response))
            ->build();

        $check = new ElasticsearchHealthCheck($client, new RecordingLogger());

        self::assertSame($expected, $check->check());
    }

    /**
     * @return iterable<string, array{string, HealthStatus}>
     */
    public static function clusterStatuses(): iterable
    {
        yield 'green' => ['green', HealthStatus::Ok];
        yield 'yellow, which is normal for a single node' => ['yellow', HealthStatus::Ok];
        yield 'red' => ['red', HealthStatus::Fail];
    }

    public function test_elasticsearch_is_unhealthy_when_its_certificate_is_not_signed_by_the_authority_it_is_verified_against(): void
    {
        $unrelated = ThrowawayAuthority::create();
        $client = new ElasticsearchClientFactory(new TracingHttpClientFactory(new NoopTracerProvider()->getTracer('tests')))
            ->create(BackingServices::url('ELASTICSEARCH_URL'), $unrelated->certificateFile(), 1.0);

        $check = new ElasticsearchHealthCheck($client, new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_elasticsearch_is_unhealthy_when_its_certificate_does_not_carry_the_name_it_is_reached_by(): void
    {
        $client = $this->clientFor(BackingServices::withHost(BackingServices::url('ELASTICSEARCH_URL'), BackingServices::addressOf('elasticsearch')));

        $check = new ElasticsearchHealthCheck($client, new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_a_failed_elasticsearch_check_does_not_log_the_password(): void
    {
        $url = BackingServices::withPassword(BackingServices::withHost(BackingServices::url('ELASTICSEARCH_URL'), '127.0.0.1'), self::SECRET);

        new ElasticsearchHealthCheck($this->clientFor(str_replace(':9200', ':1', $url)), $this->applicationLogger())->check();

        self::assertNotSame('', $this->capturedLogs()->everythingWritten());
        self::assertStringNotContainsString(self::SECRET, $this->capturedLogs()->everythingWritten());
    }

    public function test_elasticsearch_is_an_optional_check_named_elasticsearch(): void
    {
        $check = new ElasticsearchHealthCheck($this->clientFor('http://127.0.0.1:1'), new RecordingLogger());

        self::assertSame('elasticsearch', $check->name());
        self::assertFalse($check->isRequired());
    }

    private function clientFor(string $url): Client
    {
        return new ElasticsearchClientFactory(new TracingHttpClientFactory(new NoopTracerProvider()->getTracer('tests')))->create($url, BackingServices::authorityFile(), 1.0);
    }
}
