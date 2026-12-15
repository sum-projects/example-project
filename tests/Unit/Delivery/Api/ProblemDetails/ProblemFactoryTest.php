<?php declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Api\ProblemDetails;

use App\Delivery\Api\ProblemDetails\ProblemFactory;
use App\Shared\Application\Failure\ConcurrentModification;
use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Application\Failure\Violation;
use App\Tests\Support\TestFailures;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Throwable;

final class ProblemFactoryTest extends TestCase
{
    private const string PATH = '/api/v1/leads/0193a1b2';
    private const string BASE = 'https://crm.example/problems/';

    public function test_a_not_found_failure_is_a_404_with_its_code_and_message(): void
    {
        $problem = new ProblemFactory()->create(TestFailures::notFound('lead-not-found', 'No lead has this identifier.'), self::PATH);

        self::assertSame(self::BASE.'lead-not-found', $problem->type);
        self::assertSame('Lead not found', $problem->title);
        self::assertSame(404, $problem->status);
        self::assertSame('No lead has this identifier.', $problem->detail);
        self::assertSame(self::PATH, $problem->instance);
        self::assertNull($problem->violations);
    }

    public function test_a_conflict_is_a_409(): void
    {
        $problem = new ProblemFactory()->create(TestFailures::conflict('lead-not-qualified', 'Only a qualified lead can be converted.'), self::PATH);

        self::assertSame(self::BASE.'lead-not-qualified', $problem->type);
        self::assertSame('Lead not qualified', $problem->title);
        self::assertSame(409, $problem->status);
        self::assertSame('Only a qualified lead can be converted.', $problem->detail);
    }

    public function test_a_lost_optimistic_lock_is_a_409_with_the_code_of_the_buses(): void
    {
        $problem = new ProblemFactory()->create(ConcurrentModification::duringWrite(), self::PATH);

        self::assertSame(self::BASE.'concurrent-modification', $problem->type);
        self::assertSame('Concurrent modification', $problem->title);
        self::assertSame(409, $problem->status);
    }

    public function test_an_invalid_value_is_a_422(): void
    {
        $problem = new ProblemFactory()->create(TestFailures::invalid('invalid-email', 'The email is malformed.'), self::PATH);

        self::assertSame(self::BASE.'invalid-email', $problem->type);
        self::assertSame('Invalid email', $problem->title);
        self::assertSame(422, $problem->status);
        self::assertNull($problem->violations);
    }

    public function test_a_failure_of_no_known_kind_is_an_unexpected_error_that_tells_nothing(): void
    {
        $failure = TestFailures::ofNoKind('odd-failure', 'Something only the domain knows.');

        $problem = new ProblemFactory()->create($failure, self::PATH);

        self::assertSame('about:blank', $problem->type);
        self::assertSame('Internal Server Error', $problem->title);
        self::assertSame(500, $problem->status);
        self::assertNull($problem->detail);
    }

    public function test_the_violations_of_the_bus_are_reported_as_a_validation_failure(): void
    {
        $failure = ValidationFailed::withViolations([new Violation('email', 'This value is not a valid email address.'), new Violation('lastName', 'This value should not be blank.')]);

        $problem = new ProblemFactory()->create($failure, '/api/v1/leads');

        self::assertSame(self::BASE.'validation-failed', $problem->type);
        self::assertSame('Validation failed', $problem->title);
        self::assertSame(422, $problem->status);
        self::assertSame('The request contains invalid values.', $problem->detail);
        self::assertSame('/api/v1/leads', $problem->instance);
        self::assertEquals([new Violation('email', 'This value is not a valid email address.'), new Violation('lastName', 'This value should not be blank.')], $problem->violations);
    }

    public function test_a_property_of_a_violation_is_named_as_the_route_declares_it(): void
    {
        $failure = ValidationFailed::withViolations([new Violation('estimatedValueAmount', 'This value should be positive.'), new Violation('email', 'Invalid.')]);

        $problem = new ProblemFactory()->create($failure, '/api/v1/leads', ['estimatedValueAmount' => 'estimatedValue.amount']);

        self::assertEquals([new Violation('estimatedValue.amount', 'This value should be positive.'), new Violation('email', 'Invalid.')], $problem->violations);
    }

    public function test_a_request_that_cannot_be_mapped_is_reported_as_a_validation_failure_with_the_paths_of_the_request(): void
    {
        $list = new ConstraintViolationList([
            new ConstraintViolation('This value should be of type string.', null, [], null, 'email', 5),
            new ConstraintViolation('This value should be of type int.', null, [], null, 'estimatedValue.amount', 'x'),
        ]);
        $exception = new UnprocessableEntityHttpException('Unable to map.', new ValidationFailedException(null, $list));

        $problem = new ProblemFactory()->create($exception, '/api/v1/leads');

        self::assertSame(self::BASE.'validation-failed', $problem->type);
        self::assertSame('Validation failed', $problem->title);
        self::assertSame(422, $problem->status);
        self::assertSame('The request contains invalid values.', $problem->detail);
        self::assertEquals([
            new Violation('email', 'This value should be of type string.'),
            new Violation('estimatedValue.amount', 'This value should be of type int.'),
        ], $problem->violations);
    }

    public function test_an_http_exception_with_an_empty_list_of_violations_is_an_ordinary_http_exception(): void
    {
        $exception = new UnprocessableEntityHttpException('Unable to map.', new ValidationFailedException(null, new ConstraintViolationList()));

        $problem = new ProblemFactory()->create($exception, self::PATH);

        self::assertSame('about:blank', $problem->type);
        self::assertSame('Unprocessable Content', $problem->title);
        self::assertSame(422, $problem->status);
        self::assertSame('Unable to map.', $problem->detail);
        self::assertNull($problem->violations);
    }

    /**
     * @return iterable<string, array{Throwable, int, string}>
     */
    public static function provideHttpExceptionsBelow500(): iterable
    {
        yield 'a body that is not json' => [new BadRequestHttpException('Request body is not valid JSON.'), 400, 'Bad Request'];
        yield 'no route' => [new NotFoundHttpException('No route found for "GET /api/nothing".'), 404, 'Not Found'];
        yield 'a method that is not allowed' => [new MethodNotAllowedHttpException(['GET'], 'Not allowed.'), 405, 'Method Not Allowed'];
        yield 'a body that is not declared as json' => [new UnsupportedMediaTypeHttpException('The content type is not JSON.'), 415, 'Unsupported Media Type'];
        yield 'a status of a rarely used kind' => [new HttpException(429, 'Slow down.'), 429, 'Too Many Requests'];
    }

    #[DataProvider('provideHttpExceptionsBelow500')]
    public function test_an_http_exception_below_500_is_about_blank_with_the_phrase_of_its_status_and_its_message(Throwable $exception, int $status, string $title): void
    {
        $problem = new ProblemFactory()->create($exception, self::PATH);

        self::assertSame('about:blank', $problem->type);
        self::assertSame($title, $problem->title);
        self::assertSame($status, $problem->status);
        self::assertSame($exception->getMessage(), $problem->detail);
        self::assertSame(self::PATH, $problem->instance);
    }

    /**
     * @return iterable<string, array{HttpException, int}>
     */
    public static function provideRoutingFailures(): iterable
    {
        yield 'no route' => [new NotFoundHttpException('No route found for "GET http://internal-host/api/nothing" (from "https://elsewhere.example/")', new ResourceNotFoundException('No route.')), 404];
        yield 'a method that is not allowed' => [new MethodNotAllowedHttpException(['GET'], 'No route found for "DELETE http://internal-host/api/v1/leads": Method Not Allowed (Allow: GET)', new MethodNotAllowedException(['GET'])), 405];
    }

    #[DataProvider('provideRoutingFailures')]
    public function test_a_failure_of_routing_says_nothing_more_than_its_status(HttpException $exception, int $status): void
    {
        $problem = new ProblemFactory()->create($exception, self::PATH);

        self::assertSame('about:blank', $problem->type);
        self::assertSame($status, $problem->status);
        self::assertNull($problem->detail);
    }

    /**
     * @return iterable<string, array{HttpException, int, string}>
     */
    public static function provideHttpExceptionsFrom500(): iterable
    {
        yield '500' => [new HttpException(500, 'The query failed: SELECT secret FROM users.'), 500, 'Internal Server Error'];
        yield '503' => [new ServiceUnavailableHttpException(30, 'The database at 10.0.0.5 is down.'), 503, 'Service Unavailable'];
        yield '504' => [new HttpException(504, 'The upstream timed out.'), 504, 'Gateway Timeout'];
        yield 'a status with no phrase' => [new HttpException(599, 'Odd.'), 599, 'Error'];
    }

    #[DataProvider('provideHttpExceptionsFrom500')]
    public function test_an_http_exception_from_500_up_keeps_its_status_and_says_nothing_more(HttpException $exception, int $status, string $title): void
    {
        $problem = new ProblemFactory()->create($exception, self::PATH);

        self::assertSame('about:blank', $problem->type);
        self::assertSame($title, $problem->title);
        self::assertSame($status, $problem->status);
        self::assertNull($problem->detail);
    }

    public function test_anything_else_is_a_500_that_exposes_no_internals(): void
    {
        $problem = new ProblemFactory()->create(new RuntimeException('SQLSTATE[08006] password=hunter2 host=db'), self::PATH);

        self::assertSame('about:blank', $problem->type);
        self::assertSame('Internal Server Error', $problem->title);
        self::assertSame(500, $problem->status);
        self::assertNull($problem->detail);
        self::assertSame(self::PATH, $problem->instance);
        self::assertStringNotContainsString('hunter2', (string) json_encode($problem->jsonSerialize()));
    }

    public function test_the_document_has_its_members_in_the_order_of_the_rfc_and_omits_what_it_does_not_have(): void
    {
        $withViolations = new ProblemFactory()->create(ValidationFailed::withViolations([new Violation('email', 'Bad.')]), '/api/v1/leads');
        $unexpected = new ProblemFactory()->create(new LogicException('x'), '/api/v1/leads');

        self::assertSame(['type', 'title', 'status', 'detail', 'instance', 'violations'], array_keys($withViolations->jsonSerialize()));
        self::assertSame([['property' => 'email', 'message' => 'Bad.']], $withViolations->jsonSerialize()['violations']);
        self::assertSame(['type', 'title', 'status', 'instance'], array_keys($unexpected->jsonSerialize()));
    }
}
