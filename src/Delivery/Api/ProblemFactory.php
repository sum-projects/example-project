<?php declare(strict_types=1);

namespace App\Delivery\Api;

use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Application\Failure\Violation;
use App\Shared\Domain\Failure\Conflict;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\InvalidValue;
use App\Shared\Domain\Failure\NotFound;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * What a client is told about a throwable (docs/04-api.md, "Errors"; ADR 0022).
 */
final readonly class ProblemFactory
{
    private const string BASE_URI = 'https://crm.example/problems/';
    private const string VALIDATION_DETAIL = 'The request contains invalid values.';

    /**
     * @param array<string, string> $requestProperties the name in the request of each property of the command
     *                                                 or query, where the two differ; declared by the route
     */
    public function create(\Throwable $throwable, string $instance, array $requestProperties = []): Problem
    {
        if ($throwable instanceof ValidationFailed) {
            return $this->validationFailed($instance, array_map(
                static fn (Violation $violation): Violation => new Violation($requestProperties[$violation->property] ?? $violation->property, $violation->message),
                $throwable->violations,
            ));
        }

        if ($throwable instanceof HttpExceptionInterface && $throwable->getPrevious() instanceof ValidationFailedException) {
            $violations = [];
            foreach ($throwable->getPrevious()->getViolations() as $violation) {
                // A type that is a class of the channel is "object" to the client.
                $message = preg_replace('/(?<=of type )\\\\?\w+(?:\\\\\w+)+/', 'object', (string) $violation->getMessage());
                $violations[] = new Violation($violation->getPropertyPath(), $message ?? '');
            }

            if ([] !== $violations) {
                return $this->validationFailed($instance, $violations);
            }
        }

        if ($throwable instanceof Failure && null !== ($status = $this->statusOf($throwable))) {
            return new Problem(self::BASE_URI.$throwable->failureCode, $this->words($throwable->failureCode), $status, $throwable->getMessage(), $instance);
        }

        if ($throwable instanceof HttpExceptionInterface) {
            $status = $throwable->getStatusCode();

            // A server error tells the client nothing of what went wrong, whatever its status. Nor does the
            // router: its message repeats the absolute URL as the application sees it and the Referer.
            $detail = $status >= 500 || $throwable->getPrevious() instanceof RoutingException ? null : $throwable->getMessage();

            return new Problem('about:blank', Response::$statusTexts[$status] ?? 'Error', $status, $detail, $instance);
        }

        return new Problem('about:blank', Response::$statusTexts[Response::HTTP_INTERNAL_SERVER_ERROR], Response::HTTP_INTERNAL_SERVER_ERROR, null, $instance);
    }

    /**
     * @param non-empty-list<Violation> $violations
     */
    private function validationFailed(string $instance, array $violations): Problem
    {
        return new Problem(self::BASE_URI.ValidationFailed::CODE, $this->words(ValidationFailed::CODE), Response::HTTP_UNPROCESSABLE_ENTITY, self::VALIDATION_DETAIL, $instance, $violations);
    }

    private function statusOf(Failure $failure): ?int
    {
        return match (true) {
            $failure instanceof NotFound => Response::HTTP_NOT_FOUND,
            $failure instanceof Conflict => Response::HTTP_CONFLICT,
            $failure instanceof InvalidValue => Response::HTTP_UNPROCESSABLE_ENTITY,
            default => null,
        };
    }

    private function words(string $code): string
    {
        return ucfirst(str_replace('-', ' ', $code));
    }
}
