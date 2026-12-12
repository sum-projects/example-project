<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Domain\Deal;
use App\Sales\Domain\DealRepository;
use App\Tests\Support\Sales\InMemoryDealRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryDealRepositoryTest extends TestCase
{
    use DealRepositoryContract;

    private InMemoryDealRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryDealRepository();
    }

    protected function repository(): DealRepository
    {
        return $this->repository;
    }

    protected function store(Deal $deal): void
    {
        $this->repository->save($deal);
    }
}
