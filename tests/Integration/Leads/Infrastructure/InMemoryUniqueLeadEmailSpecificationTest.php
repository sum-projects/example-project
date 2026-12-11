<?php declare(strict_types=1);

namespace App\Tests\Integration\Leads\Infrastructure;

use App\Leads\Domain\Lead;
use App\Leads\Domain\UniqueLeadEmailSpecification;
use App\Tests\Support\Leads\InMemoryLeadRepository;
use App\Tests\Support\Leads\InMemoryUniqueLeadEmailSpecification;
use PHPUnit\Framework\TestCase;

final class InMemoryUniqueLeadEmailSpecificationTest extends TestCase
{
    use UniqueLeadEmailSpecificationContract;

    private InMemoryLeadRepository $leads;

    protected function setUp(): void
    {
        $this->leads = new InMemoryLeadRepository();
    }

    protected function specification(): UniqueLeadEmailSpecification
    {
        return new InMemoryUniqueLeadEmailSpecification($this->leads);
    }

    protected function store(Lead $lead): void
    {
        $this->leads->save($lead);
    }
}
