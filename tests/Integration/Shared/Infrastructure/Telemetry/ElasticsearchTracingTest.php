<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Telemetry;

use App\Shared\Infrastructure\Elasticsearch\ElasticsearchClientFactory;
use App\Shared\Infrastructure\Telemetry\HttpClient\TracingHttpClientFactory;
use App\Tests\Support\Telemetry\RecordedSpans;
use App\Tests\Support\Telemetry\SpanRecorder;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastic\Transport\Exception\NoNodeAvailableException;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Psr18NetworkException;

final class ElasticsearchTracingTest extends TestCase
{
    public function test_a_request_under_an_active_span_gives_a_client_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientFor($recorder, $_SERVER['ELASTICSEARCH_URL'] ?? '');

        $recorder->inRootSpan('request', static fn (): mixed => $client->info());

        $root = $recorder->spans()[1];
        $spans = $recorder->spansBelow('request');
        self::assertCount(1, $spans);
        self::assertSame('GET', $spans[0]->getName());
        self::assertSame(SpanKind::KIND_CLIENT, $spans[0]->getKind());
        self::assertSame($root->getSpanId(), $spans[0]->getParentSpanId());
        self::assertSame(200, $spans[0]->getAttributes()->get('http.response.status_code'));
        self::assertSame(StatusCode::STATUS_UNSET, $spans[0]->getStatus()->getCode());
    }

    public function test_a_request_without_an_active_span_gives_no_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientFor($recorder, $_SERVER['ELASTICSEARCH_URL'] ?? '');

        $client->info();

        self::assertSame([], $recorder->spans());
    }

    public function test_an_error_response_sets_the_error_status_of_the_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientFor($recorder, $_SERVER['ELASTICSEARCH_URL'] ?? '');

        try {
            $recorder->inRootSpan('request', static fn (): mixed => $client->indices()->get(['index' => 'tests-index-that-does-not-exist']));
            self::fail('The request should have been refused.');
        } catch (ClientResponseException) {
            // Expected.
        }

        $span = $recorder->spansBelow('request')[0];
        self::assertSame(StatusCode::STATUS_ERROR, $span->getStatus()->getCode());
        self::assertSame(404, $span->getAttributes()->get('http.response.status_code'));
        self::assertSame('404', $span->getAttributes()->get('error.type'));
    }

    public function test_an_unreachable_cluster_sets_the_error_status_of_the_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientFor($recorder, 'http://127.0.0.1:1');

        try {
            $recorder->inRootSpan('request', static fn (): mixed => $client->info());
            self::fail('The cluster should not have been reached.');
        } catch (NoNodeAvailableException) {
            // Expected.
        }

        $span = $recorder->spansBelow('request')[0];
        self::assertSame(StatusCode::STATUS_ERROR, $span->getStatus()->getCode());
        self::assertSame('exception', $span->getEvents()[0]->getName());
        self::assertSame(Psr18NetworkException::class, $span->getEvents()[0]->getAttributes()->get('exception.type'));
        self::assertSame('', $span->getStatus()->getDescription());
        // What the exception says about the failure stays in the log.
        self::assertStringNotContainsString('refused', RecordedSpans::everythingIn($span));
        self::assertStringNotContainsString('Failed to connect', RecordedSpans::everythingIn($span));
    }

    public function test_the_span_names_the_host_and_never_the_query_string_or_credentials(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientFor($recorder, 'http://user:password@127.0.0.1:1');

        try {
            $recorder->inRootSpan('request', static fn (): mixed => $client->search(['index' => 'tests-index', 'q' => 'secret-term']));
        } catch (NoNodeAvailableException) {
            // Expected: only the span matters here.
        }

        $attributes = $recorder->spansBelow('request')[0]->getAttributes();
        self::assertSame('127.0.0.1', $attributes->get('server.address'));
        $url = $attributes->get('url.full');
        self::assertIsString($url);
        self::assertStringNotContainsString('secret-term', $url);
        self::assertStringNotContainsString('password', $url);
    }

    private function clientFor(SpanRecorder $recorder, mixed $url): Client
    {
        self::assertIsString($url);

        return new ElasticsearchClientFactory(new TracingHttpClientFactory($recorder->tracer()))->create($url);
    }
}
