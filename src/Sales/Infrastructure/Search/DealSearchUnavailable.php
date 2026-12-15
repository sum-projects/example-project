<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use Override;
use RuntimeException;
use Symfony\Component\Messenger\Exception\RecoverableExceptionInterface;
use Throwable;

final class DealSearchUnavailable extends RuntimeException implements RecoverableExceptionInterface
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    #[Override]
    public function getRetryDelay(): ?int
    {
        return null;
    }

    public function forceRetry(): bool
    {
        return true;
    }
}
