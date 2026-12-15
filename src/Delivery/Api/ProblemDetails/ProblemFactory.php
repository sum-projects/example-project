<?php declare(strict_types=1);

namespace App\Delivery\Api\ProblemDetails;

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
use Throwable;

final readonly class ProblemFactory
{
    private const string BASE_URI = 'https://crm.example/problems/';
    private const string NO_FAILURE_CODE = 'about:blank';
    private const string VALIDATION_DETAIL = 'The request contains invalid values.';
    private const string CLASS_NAME_IN_A_TYPE_MESSAGE = '/(?<=of type )\\\\?\w+(?:\\\\\w+)+/';

    /**
     * @param array<string, string> $requestNameByProperty
     */
    public function create(Throwable $throwable, string $instance, array $requestNameByProperty = []): Problem
    {
        if ($throwable instanceof ValidationFailed) {
            return $this->validationFailed($instance, array_map(
                static fn (Violation $violation): Violation => new Violation($requestNameByProperty[$violation->property] ?? $violation->property, $violation->message),
                $throwable->violations,
            ));
        }

        if ($throwable instanceof HttpExceptionInterface && $throwable->getPrevious() instanceof ValidationFailedException) {
            $violations = [];
            foreach ($throwable->getPrevious()->getViolations() as $violation) {
                $message = preg_replace(self::CLASS_NAME_IN_A_TYPE_MESSAGE, 'object', (string) $violation->getMessage());
                $violations[] = new Violation($violation->getPropertyPath(), $message ?? '');
            }

            if ([] !== $violations) {
                return $this->validationFailed($instance, $violations);
            }
        }

        if ($throwable instanceof Failure && null !== ($status = $this->statusOf($throwable))) {
            return new Problem(
                type: self::BASE_URI.$throwable->failureCode,
                title: $this->words($throwable->failureCode),
                status: $status,
                instance: $instance,
                detail: $throwable->getMessage(),
                violations: null,
            );
        }

        if ($throwable instanceof HttpExceptionInterface) {
            $status = $throwable->getStatusCode();

            $isServerError = $status >= Response::HTTP_INTERNAL_SERVER_ERROR;
            $isRoutingError = $throwable->getPrevious() instanceof RoutingException;
            $detail = $isServerError || $isRoutingError ? null : $throwable->getMessage();

            return new Problem(
                type: self::NO_FAILURE_CODE,
                title: Response::$statusTexts[$status] ?? 'Error',
                status: $status,
                instance: $instance,
                detail: $detail,
                violations: null,
            );
        }

        return new Problem(
            type: self::NO_FAILURE_CODE,
            title: Response::$statusTexts[Response::HTTP_INTERNAL_SERVER_ERROR],
            status: Response::HTTP_INTERNAL_SERVER_ERROR,
            instance: $instance,
            detail: null,
            violations: null,
        );
    }

    public function unauthorized(string $instance, string $detail): Problem
    {
        return new Problem(
            type: self::NO_FAILURE_CODE,
            title: Response::$statusTexts[Response::HTTP_UNAUTHORIZED],
            status: Response::HTTP_UNAUTHORIZED,
            instance: $instance,
            detail: $detail,
            violations: null,
        );
    }

    /**
     * @param non-empty-list<Violation> $violations
     */
    private function validationFailed(string $instance, array $violations): Problem
    {
        return new Problem(
            type: self::BASE_URI.ValidationFailed::CODE,
            title: $this->words(ValidationFailed::CODE),
            status: Response::HTTP_UNPROCESSABLE_ENTITY,
            instance: $instance,
            detail: self::VALIDATION_DETAIL,
            violations: $violations,
        );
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
