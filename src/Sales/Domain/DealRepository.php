<?php declare(strict_types=1);

namespace App\Sales\Domain;

use App\Sales\Domain\Failure\DealNotFound;

interface DealRepository
{
    /**
     * @throws DealNotFound
     */
    public function get(DealId $id): Deal;

    public function save(Deal $deal): void;

    public function exists(DealId $id): bool;
}
