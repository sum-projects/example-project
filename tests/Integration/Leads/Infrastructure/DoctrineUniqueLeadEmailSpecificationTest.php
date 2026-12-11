<?php declare(strict_types=1);

namespace App\Tests\Integration\Leads\Infrastructure;

use App\Leads\Domain\Lead;
use App\Leads\Domain\UniqueLeadEmailSpecification;
use App\Leads\Infrastructure\Persistence\DoctrineLeadRepository;
use App\Leads\Infrastructure\Persistence\DoctrineUniqueLeadEmailSpecification;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineUniqueLeadEmailSpecificationTest extends SharedKernelTestCase
{
    use RollsBackTransaction;
    use UniqueLeadEmailSpecificationContract;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    protected function specification(): UniqueLeadEmailSpecification
    {
        return new DoctrineUniqueLeadEmailSpecification($this->connection());
    }

    protected function store(Lead $lead): void
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        new DoctrineLeadRepository($manager)->save($lead);
        $manager->flush();
        $manager->clear();
    }
}
