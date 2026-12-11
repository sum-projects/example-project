<?php declare(strict_types=1);

namespace App\Tests\Integration\Leads\Infrastructure;

use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadRepository;
use App\Tests\Support\Leads\InMemoryLeadRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryLeadRepositoryTest extends TestCase
{
    use LeadRepositoryContract;

    private InMemoryLeadRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryLeadRepository();
    }

    protected function repository(): LeadRepository
    {
        return $this->repository;
    }

    protected function store(Lead $lead): void
    {
        $this->repository->save($lead);
    }
}
