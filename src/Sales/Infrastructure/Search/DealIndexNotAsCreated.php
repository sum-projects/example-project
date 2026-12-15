<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use RuntimeException;

final class DealIndexNotAsCreated extends RuntimeException
{
    public function __construct(string $index)
    {
        parent::__construct(\sprintf('The index %s does not carry the mapping it was created with; it was deleted and recreated by a write while it was being filled.', $index));
    }
}
