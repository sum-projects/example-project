<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\HttpClient;

use App\Shared\Infrastructure\Telemetry\ActiveSpan;
use App\Shared\Infrastructure\Telemetry\SpanFailure;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\SemConv\Attributes\ErrorAttributes;
use OpenTelemetry\SemConv\Attributes\HttpAttributes;
use OpenTelemetry\SemConv\Attributes\ServerAttributes;
use OpenTelemetry\SemConv\Attributes\UrlAttributes;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A client span per outgoing request. A request made outside any traced work starts no trace of
 * its own: it would be a trace of one span, for every health probe.
 */
final readonly class TracingHttpClient implements ClientInterface
{
    public function __construct(
        private ClientInterface $inner,
        private TracerInterface $tracer,
    ) {
    }

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        if (null === ActiveSpan::context()) {
            return $this->inner->sendRequest($request);
        }

        $uri = $request->getUri();
        $method = $request->getMethod();
        $span = $this->tracer->spanBuilder('' === $method ? 'HTTP' : $method)
            ->setSpanKind(SpanKind::KIND_CLIENT)
            ->setAttribute(HttpAttributes::HTTP_REQUEST_METHOD, $request->getMethod())
            ->setAttribute(ServerAttributes::SERVER_ADDRESS, $uri->getHost())
            // Without the query string and the user info: only the place being called.
            ->setAttribute(UrlAttributes::URL_FULL, $uri->withQuery('')->withUserInfo('')->withFragment('')->__toString())
            ->startSpan();
        $scope = $span->activate();

        try {
            $response = $this->inner->sendRequest($request);
            $span->setAttribute(HttpAttributes::HTTP_RESPONSE_STATUS_CODE, $response->getStatusCode());
            if ($response->getStatusCode() >= 400) {
                $span->setStatus(StatusCode::STATUS_ERROR);
                $span->setAttribute(ErrorAttributes::ERROR_TYPE, (string) $response->getStatusCode());
            }

            return $response;
        } catch (\Throwable $exception) {
            SpanFailure::record($span, $exception);

            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }
}
