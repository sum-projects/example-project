<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use RuntimeException;

final class DealPageBeyondSearchWindow extends RuntimeException
{
    public function __construct(public readonly int $from, public readonly int $total)
    {
        parent::__construct(\sprintf('The page starts at match %d, past the search window of the index, and %d deals match.', $from, $total));
    }
}
