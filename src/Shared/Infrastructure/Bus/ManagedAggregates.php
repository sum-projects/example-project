<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\AggregateRoot;

interface ManagedAggregates
{
    /**
     * @return list<AggregateRoot>
     */
    public function all(): array;
}
