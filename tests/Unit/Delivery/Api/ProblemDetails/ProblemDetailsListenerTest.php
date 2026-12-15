<?php declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Api\ProblemDetails;

use App\Delivery\Api\ProblemDetails\ProblemDetailsListener;
use App\Delivery\Api\ProblemDetails\ProblemFactory;
use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Application\Failure\Violation;
use App\Tests\Support\JsonReplies;
use App\Tests\Support\TestFailures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Throwable;

final class ProblemDetailsListenerTest extends TestCase
{
    public function test_an_error_under_api_is_answered_as_problem_details(): void
    {
        $event = $this->handle(Request::create('/api/v1/leads/0193a1b2'), new RuntimeException('internal'));

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(500, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Internal Server Error', 'status' => 500, 'instance' => '/api/v1/leads/0193a1b2'],
            $this->body($event),
        );
    }

    public function test_the_status_of_the_response_is_the_status_of_the_problem(): void
    {
        $failure = TestFailures::conflict('lead-not-qualified', 'Not qualified.');

        $event = $this->handle(Request::create('/api/v1/leads/x/convert', 'POST'), $failure);

        self::assertSame(409, $event->getResponse()?->getStatusCode());
        self::assertSame('Not qualified.', $this->body($event)['detail']);
    }

    public function test_the_headers_of_an_http_exception_are_kept(): void
    {
        $event = $this->handle(Request::create('/api/v1/leads', 'DELETE'), new MethodNotAllowedHttpException(['GET', 'POST']));

        $response = $event->getResponse();
        self::assertSame(405, $response?->getStatusCode());
        self::assertSame('GET, POST', $response->headers->get('Allow'));
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    public function test_a_header_given_as_a_list_of_values_is_kept_as_one_joined_value(): void
    {
        $event = $this->handle(Request::create('/api/v1/leads'), new HttpException(429, 'Slow down.', headers: ['Link' => ['</a>', '</b>']]));

        self::assertSame('</a>, </b>', $event->getResponse()?->headers->get('Link'));
    }

    public function test_a_server_error_of_the_framework_keeps_its_status_and_its_headers_and_has_no_detail(): void
    {
        $event = $this->handle(Request::create('/api/v1/leads'), new ServiceUnavailableHttpException(30, 'The database is down.'));

        $response = $event->getResponse();
        self::assertSame(503, $response?->getStatusCode());
        self::assertSame('30', $response->headers->get('Retry-After'));
        self::assertArrayNotHasKey('detail', $this->body($event));
        self::assertStringNotContainsString('database', (string) $response->getContent());
    }

    public function test_a_violation_is_named_as_the_route_declares_it(): void
    {
        $request = Request::create('/api/v1/leads', 'POST');
        $request->attributes->set(ProblemDetailsListener::VIOLATION_PROPERTIES, ['estimatedValueAmount' => 'estimatedValue.amount']);

        $event = $this->handle($request, ValidationFailed::withViolations([new Violation('estimatedValueAmount', 'Too small.')]));

        self::assertSame([['property' => 'estimatedValue.amount', 'message' => 'Too small.']], $this->body($event)['violations']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideDeclarationsThatAreNoTranslation(): iterable
    {
        yield 'not an array' => ['estimatedValue.amount'];
        yield 'a name that is no string' => [['estimatedValueAmount' => 5]];
        yield 'a property that is no string' => [[0 => 'estimatedValue.amount']];
    }

    #[DataProvider('provideDeclarationsThatAreNoTranslation')]
    public function test_a_declaration_that_is_no_map_of_names_is_ignored(mixed $declared): void
    {
        $request = Request::create('/api/v1/leads', 'POST');
        $request->attributes->set(ProblemDetailsListener::VIOLATION_PROPERTIES, $declared);

        $event = $this->handle($request, ValidationFailed::withViolations([new Violation('estimatedValueAmount', 'Too small.')]));

        self::assertSame([['property' => 'estimatedValueAmount', 'message' => 'Too small.']], $this->body($event)['violations']);
    }

    public function test_a_path_that_is_not_utf8_does_not_break_the_answer(): void
    {
        $request = new Request(server: ['REQUEST_URI' => "/api/v1/leads/\xFF\xFE"]);

        $event = $this->handle($request, new RuntimeException('internal'));

        $response = $event->getResponse();
        self::assertSame(500, $response?->getStatusCode());
        $body = $this->body($event);
        self::assertIsString($body['instance']);
        self::assertStringStartsWith('/api/v1/leads/', $body['instance']);
        self::assertStringContainsString("\u{FFFD}", $body['instance']);
    }

    public function test_slashes_and_unicode_are_written_as_they_are(): void
    {
        $event = $this->handle(Request::create('/api/v1/leads/zażółć'), new RuntimeException('internal'));

        self::assertStringContainsString('/api/v1/leads/', (string) $event->getResponse()?->getContent());
        self::assertStringNotContainsString('\/', (string) $event->getResponse()?->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePathsOutsideTheApi(): iterable
    {
        yield 'health' => ['/health'];
        yield 'the root' => ['/'];
        yield 'a path that only starts like the api' => ['/apiary/v1'];
        yield 'the api in the middle' => ['/v1/api/leads'];
    }

    #[DataProvider('providePathsOutsideTheApi')]
    public function test_an_error_outside_api_is_left_to_the_framework(string $path): void
    {
        $event = $this->handle(Request::create($path), new RuntimeException('internal'));

        self::assertNull($event->getResponse());
    }

    public function test_an_error_of_a_sub_request_is_left_to_the_framework(): void
    {
        $event = $this->handle(Request::create('/api/v1/leads'), new RuntimeException('internal'), HttpKernelInterface::SUB_REQUEST);

        self::assertNull($event->getResponse());
    }

    private function handle(Request $request, Throwable $throwable, int $type = HttpKernelInterface::MAIN_REQUEST): ExceptionEvent
    {
        $event = new ExceptionEvent(self::createStub(HttpKernelInterface::class), $request, $type, $throwable);

        new ProblemDetailsListener(new ProblemFactory(), JsonReplies::renderer())($event);

        return $event;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(ExceptionEvent $event): array
    {
        $body = json_decode((string) $event->getResponse()?->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return array_combine(array_map(strval(...), array_keys($body)), $body);
    }
}
