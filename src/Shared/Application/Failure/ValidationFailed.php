<?php declare(strict_types=1);

namespace App\Shared\Application\Failure;

use App\Shared\Domain\Failure\InvalidValue;
use LogicException;

final class ValidationFailed extends InvalidValue
{
    public const string CODE = 'validation-failed';

    /**
     * @param non-empty-list<Violation> $violations
     */
    private function __construct(public readonly array $violations)
    {
        parent::__construct(self::CODE, 'The message breaks the constraints declared on it.');
    }

    /**
     * @param list<Violation> $violations
     */
    public static function withViolations(array $violations): self
    {
        if ([] === $violations) {
            throw new LogicException('A validation failure needs at least one violation.');
        }

        return new self($violations);
    }
}
