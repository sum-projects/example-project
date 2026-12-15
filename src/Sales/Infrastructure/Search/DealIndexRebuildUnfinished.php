<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use RuntimeException;

final class DealIndexRebuildUnfinished extends RuntimeException
{
    /**
     * @param list<string> $indexes
     */
    public function __construct(array $indexes)
    {
        parent::__construct(\sprintf('The alias does not point to %s, the trace of an unfinished or concurrent rebuild. Run the rebuild with --discard-unfinished to delete it first.', implode(', ', $indexes)));
    }
}
