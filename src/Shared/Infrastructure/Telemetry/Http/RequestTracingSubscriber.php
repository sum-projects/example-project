<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Http;

use App\Shared\Infrastructure\Telemetry\SpanFailure;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\Context\ScopeInterface;
use OpenTelemetry\SemConv\Attributes\HttpAttributes;
use OpenTelemetry\SemConv\Attributes\UrlAttributes;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The server span of a request. It continues the trace of the caller when the request carries
 * a traceparent, and ends when the response is ready, so the span measures the work and not the
 * time the response takes to reach the client.
 */
final readonly class RequestTracingSubscriber
{
    private const string SPAN = '_telemetry_span';
    private const string SCOPE = '_telemetry_scope';

    // The health endpoint is probed every few seconds, and a trace of each probe is noise.
    private const string UNTRACED_PATH = '/health';

    public function __construct(private TracerInterface $tracer)
    {
    }

    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: KernelEvents::REQUEST, priority: 4096)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || self::UNTRACED_PATH === $request->getPathInfo()) {
            return;
        }

        $carrier = array_filter([
            'traceparent' => $request->headers->get('traceparent'),
            'tracestate' => $request->headers->get('tracestate'),
        ], static fn (?string $value): bool => null !== $value);
        $parent = TraceContextPropagator::getInstance()->extract($carrier);

        $span = $this->tracer->spanBuilder($this->spanName($request->getMethod(), null))
            ->setParent($parent)
            ->setSpanKind(SpanKind::KIND_SERVER)
            ->setAttribute(HttpAttributes::HTTP_REQUEST_METHOD, $request->getMethod())
            ->setAttribute(UrlAttributes::URL_PATH, $request->getPathInfo())
            ->startSpan();

        $request->attributes->set(self::SPAN, $span);
        $request->attributes->set(self::SCOPE, $span->activate());
    }

    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: KernelEvents::EXCEPTION, priority: 4096)]
    public function onException(ExceptionEvent $event): void
    {
        $span = $event->getRequest()->attributes->get(self::SPAN);
        if ($span instanceof SpanInterface) {
            // The status of the span follows the response: a failure that answers 404 is not an error of the server.
            SpanFailure::record($span, $event->getThrowable(), markFailed: false);
        }
    }

    #[\Symfony\Component\EventDispatcher\Attribute\AsEventListener(event: KernelEvents::RESPONSE, priority: -4096)]
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $span = $request->attributes->get(self::SPAN);
        $scope = $request->attributes->get(self::SCOPE);
        if (!$event->isMainRequest() || !$span instanceof SpanInterface || !$scope instanceof ScopeInterface) {
            return;
        }

        // The route is known only now. Its name, not its path, so the span name has few values.
        $route = $request->attributes->get('_route');
        $span->updateName($this->spanName($request->getMethod(), \is_string($route) ? $route : null));

        $status = $event->getResponse()->getStatusCode();
        $span->setAttribute(HttpAttributes::HTTP_RESPONSE_STATUS_CODE, $status);
        if ($status >= 500) {
            $span->setStatus(StatusCode::STATUS_ERROR);
        }

        $scope->detach();
        $span->end();
        $request->attributes->remove(self::SPAN);
        $request->attributes->remove(self::SCOPE);
    }

    /**
     * @return non-empty-string
     */
    private function spanName(string $method, ?string $route): string
    {
        if ('' === $method) {
            return 'HTTP';
        }

        return null === $route ? $method : \sprintf('%s %s', $method, $route);
    }
}
