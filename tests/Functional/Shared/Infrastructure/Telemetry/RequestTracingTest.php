<?php declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Telemetry;

use App\Shared\Infrastructure\Telemetry\ActiveSpan;
use App\Shared\Infrastructure\Telemetry\Http\RequestTracingSubscriber;
use App\Tests\Support\Security\CachedKeys;
use App\Tests\Support\Security\TestTokens;
use App\Tests\Support\Telemetry\RecordedSpans;
use App\Tests\Support\Telemetry\SpanRecorder;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final class RequestTracingTest extends WebTestCase
{
    private const string TRACE_ID = '0af7651916cd43dd8448eb211c80319c';
    private const string PARENT_SPAN_ID = 'b7ad6b7169203331';

    public function test_a_request_gives_a_server_span_named_by_method_and_route(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientWhoseOnlyRouteIsTheGivenController($recorder, static fn (): Response => new Response('done'));

        $client->request('GET', '/traced');

        $spans = $recorder->spans();
        self::assertCount(1, $spans);
        self::assertSame('GET traced_route', $spans[0]->getName());
        self::assertSame(SpanKind::KIND_SERVER, $spans[0]->getKind());
        self::assertSame('GET', $spans[0]->getAttributes()->get('http.request.method'));
        self::assertSame('/traced', $spans[0]->getAttributes()->get('url.path'));
        self::assertSame(200, $spans[0]->getAttributes()->get('http.response.status_code'));
        self::assertSame(StatusCode::STATUS_UNSET, $spans[0]->getStatus()->getCode());
    }

    public function test_a_request_without_traceparent_starts_a_new_trace(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientWhoseOnlyRouteIsTheGivenController($recorder, static fn (): Response => new Response('done'));

        $client->request('GET', '/traced');

        $span = $recorder->spans()[0];
        self::assertContains($span->getParentSpanId(), ['', '0000000000000000']);
        self::assertNotSame(self::TRACE_ID, $span->getTraceId());
    }

    public function test_a_request_with_a_traceparent_continues_the_trace_of_the_caller(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientWhoseOnlyRouteIsTheGivenController($recorder, static fn (): Response => new Response('done'));

        $client->request('GET', '/traced', server: [
            'HTTP_TRACEPARENT' => sprintf('00-%s-%s-01', self::TRACE_ID, self::PARENT_SPAN_ID),
        ]);

        $span = $recorder->spans()[0];
        self::assertSame(self::TRACE_ID, $span->getTraceId());
        self::assertSame(self::PARENT_SPAN_ID, $span->getParentSpanId());
    }

    public function test_the_server_span_is_active_while_the_request_is_handled_and_detached_afterwards(): void
    {
        $recorder = SpanRecorder::create();
        $activeInside = null;
        $client = $this->clientWhoseOnlyRouteIsTheGivenController($recorder, static function () use (&$activeInside): Response {
            $activeInside = ActiveSpan::context()?->getSpanId();

            return new Response('done');
        });

        $client->request('GET', '/traced');

        self::assertSame($recorder->spans()[0]->getSpanId(), $activeInside);
        self::assertNull(ActiveSpan::context());
    }

    public function test_a_failing_request_sets_the_error_status_of_the_server_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientWhoseOnlyRouteIsTheGivenController($recorder, static function (): never {
            throw new RuntimeException('The controller failed.');
        });

        $client->request('GET', '/traced');

        self::assertResponseStatusCodeSame(500);
        $span = $recorder->spans()[0];
        self::assertSame(StatusCode::STATUS_ERROR, $span->getStatus()->getCode());
        self::assertSame(500, $span->getAttributes()->get('http.response.status_code'));
        self::assertSame('exception', $span->getEvents()[0]->getName());
        self::assertSame(RuntimeException::class, $span->getEvents()[0]->getAttributes()->get('exception.type'));
        self::assertStringNotContainsString('The controller failed.', RecordedSpans::everythingIn($span));
        self::assertNull(ActiveSpan::context());
    }

    public function test_a_request_that_ends_in_a_404_by_an_exception_is_no_error_of_the_server_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientWhoseOnlyRouteIsTheGivenController($recorder, static function (): never {
            throw new NotFoundHttpException('No customer 4711.');
        });

        $client->request('GET', '/traced');

        self::assertResponseStatusCodeSame(404);
        $span = $recorder->spans()[0];
        self::assertSame(404, $span->getAttributes()->get('http.response.status_code'));
        self::assertSame(StatusCode::STATUS_UNSET, $span->getStatus()->getCode());
        self::assertNull($span->getAttributes()->get('error.type'));
        self::assertStringNotContainsString('No customer 4711.', RecordedSpans::everythingIn($span));
    }

    public function test_a_client_error_does_not_set_the_error_status_of_the_server_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientWhoseOnlyRouteIsTheGivenController($recorder, static fn (): Response => new Response('missing', Response::HTTP_NOT_FOUND));

        $client->request('GET', '/traced');

        $span = $recorder->spans()[0];
        self::assertSame(404, $span->getAttributes()->get('http.response.status_code'));
        self::assertSame(StatusCode::STATUS_UNSET, $span->getStatus()->getCode());
    }

    public function test_the_health_endpoint_gives_no_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = self::createClient();
        $this->subscribe($client, $recorder);

        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $recorder->spans());
    }

    public function test_the_subject_of_an_authenticated_request_is_the_user_of_its_server_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = self::createClient();
        CachedKeys::clearThoseOfEarlierRuns($client->getContainer());
        $this->subscribe($client, $recorder);

        $client->request('GET', '/api/v1/leads', server: ['HTTP_AUTHORIZATION' => 'Bearer '.TestTokens::valid()]);

        self::assertResponseStatusCodeSame(200);
        $spans = $recorder->spans();
        self::assertCount(1, $spans);
        self::assertSame(TestTokens::REPRESENTATIVE, $spans[0]->getAttributes()->get('user.id'));
    }

    public function test_a_request_refused_for_its_token_has_no_user_on_its_server_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = self::createClient();
        CachedKeys::clearThoseOfEarlierRuns($client->getContainer());
        $this->subscribe($client, $recorder);

        $client->request('GET', '/api/v1/leads', server: ['HTTP_AUTHORIZATION' => 'Bearer '.TestTokens::valid(['aud' => ['another-api']])]);

        self::assertResponseStatusCodeSame(401);
        $spans = $recorder->spans();
        self::assertCount(1, $spans);
        self::assertNull($spans[0]->getAttributes()->get('user.id'));
    }

    public function test_a_request_that_carries_no_token_has_no_user_on_its_server_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = $this->clientWhoseOnlyRouteIsTheGivenController($recorder, static fn (): Response => new Response('done'));

        $client->request('GET', '/traced');

        self::assertNull($recorder->spans()[0]->getAttributes()->get('user.id'));
    }

    public function test_the_token_of_a_request_is_in_no_attribute_of_its_span(): void
    {
        $recorder = SpanRecorder::create();
        $client = self::createClient();
        CachedKeys::clearThoseOfEarlierRuns($client->getContainer());
        $this->subscribe($client, $recorder);
        $token = TestTokens::valid();

        $client->request('GET', '/api/v1/leads', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);

        self::assertStringNotContainsString($token, RecordedSpans::everythingIn($recorder->spans()[0]));
    }

    public function test_a_request_is_served_when_telemetry_is_off_and_no_collector_runs(): void
    {
        $client = self::createClient();

        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(200);
        self::assertNull(ActiveSpan::context());
    }

    /**
     * @param callable(): Response $controller
     */
    private function clientWhoseOnlyRouteIsTheGivenController(SpanRecorder $recorder, callable $controller): KernelBrowser
    {
        $client = self::createClient();
        $this->subscribe($client, $recorder);

        $this->dispatcher($client)->addListener(
            KernelEvents::REQUEST,
            static function (RequestEvent $event) use ($controller): void {
                $isTheErrorPageSubRequestThatKeepsItsOwnController = !$event->isMainRequest();
                if ($isTheErrorPageSubRequestThatKeepsItsOwnController) {
                    return;
                }

                $event->getRequest()->attributes->set('_route', 'traced_route');
                $event->getRequest()->attributes->set('_controller', $controller);
            },
            64,
        );

        return $client;
    }

    private function subscribe(KernelBrowser $client, SpanRecorder $recorder): void
    {
        $subscriber = new RequestTracingSubscriber($recorder->tracer(), $client->getContainer()->get('security.token_storage'));
        $dispatcher = $this->dispatcher($client);
        $this->removeTheApplicationsOwnTracingSubscriber($dispatcher);
        $dispatcher->addListener(KernelEvents::REQUEST, $subscriber->onRequest(...), 4096);
        $dispatcher->addListener(KernelEvents::EXCEPTION, $subscriber->onException(...), 4096);
        $dispatcher->addListener(KernelEvents::RESPONSE, $subscriber->onResponse(...), -4096);
    }

    private function removeTheApplicationsOwnTracingSubscriber(EventDispatcherInterface $dispatcher): void
    {
        foreach ([KernelEvents::REQUEST, KernelEvents::EXCEPTION, KernelEvents::RESPONSE] as $eventName) {
            foreach ($dispatcher->getListeners($eventName) as $listener) {
                if (\is_array($listener) && $listener[0] instanceof RequestTracingSubscriber) {
                    $dispatcher->removeListener($eventName, $listener);
                }
            }
        }
    }

    private function dispatcher(KernelBrowser $client): EventDispatcherInterface
    {
        $dispatcher = $client->getContainer()->get('event_dispatcher');

        return $dispatcher;
    }
}
