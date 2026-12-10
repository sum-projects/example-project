<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\AggregateRoot;

/**
 * The aggregates the persistence layer holds at this moment, including the ones about to be
 * removed, so that the events of a removal are not lost.
 */
interface ManagedAggregates
{
    /**
     * @return list<AggregateRoot>
     */
    public function all(): array;
}
