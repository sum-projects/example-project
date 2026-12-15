<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use RuntimeException;

final class DealDocumentRefused extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorType)
    {
        parent::__construct(\sprintf('Elasticsearch refused a request on the deals index with status %d (%s).', $status, $errorType));
    }
}
