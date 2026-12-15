<?php declare(strict_types=1);

namespace App\Shared\Domain\Failure;

use LogicException;
use RuntimeException;
use Throwable;

abstract class Failure extends RuntimeException
{
    private const string LOWER_CASE_WORDS_JOINED_BY_SINGLE_HYPHENS = '/^[a-z0-9]+(-[a-z0-9]+)*$/D';

    /**
     * @param non-empty-string $failureCode
     */
    protected function __construct(
        public readonly string $failureCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        if (1 !== preg_match(self::LOWER_CASE_WORDS_JOINED_BY_SINGLE_HYPHENS, $failureCode)) {
            throw new LogicException(\sprintf('The failure code "%s" is not lower-case words joined by hyphens.', $failureCode));
        }

        parent::__construct($message, 0, $previous);
    }
}
