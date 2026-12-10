<?php declare(strict_types=1);

namespace App\Shared\Domain\Failure;

abstract class Failure extends \RuntimeException
{
    // Lower-case words joined by single hyphens; D keeps "$" from accepting a trailing newline.
    private const string CODE_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/D';

    /**
     * @param non-empty-string $failureCode
     */
    protected function __construct(
        public readonly string $failureCode,
        string $message,
        ?\Throwable $previous = null,
    ) {
        if (1 !== preg_match(self::CODE_PATTERN, $failureCode)) {
            throw new \LogicException(\sprintf('The failure code "%s" is not lower-case words joined by hyphens.', $failureCode));
        }

        parent::__construct($message, 0, $previous);
    }
}
