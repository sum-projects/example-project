<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Domain\Deal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealRepository;
use Override;

final class BlindableDealRepository implements DealRepository
{
    private bool $blind = false;

    public function __construct(private readonly DealRepository $inner)
    {
    }

    public function blind(): void
    {
        $this->blind = true;
    }

    #[Override]
    public function get(DealId $id): Deal
    {
        return $this->inner->get($id);
    }

    #[Override]
    public function save(Deal $deal): void
    {
        $this->inner->save($deal);
    }

    #[Override]
    public function exists(DealId $id): bool
    {
        return !$this->blind && $this->inner->exists($id);
    }
}
