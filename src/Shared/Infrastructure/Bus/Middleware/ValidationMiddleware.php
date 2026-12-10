<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Middleware;

use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Application\Failure\Violation;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Checks a command or a query against the constraints declared on it, before any transaction is
 * opened, and reports every violation at once as the shared failure type.
 */
final readonly class ValidationMiddleware implements MiddlewareInterface
{
    public function __construct(private ValidatorInterface $validator)
    {
    }

    #[\Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $violations = [];
        foreach ($this->validator->validate($envelope->getMessage()) as $violation) {
            $violations[] = new Violation($violation->getPropertyPath(), (string) $violation->getMessage());
        }

        if ([] !== $violations) {
            throw ValidationFailed::withViolations($violations);
        }

        return $stack->next()->handle($envelope, $stack);
    }
}
