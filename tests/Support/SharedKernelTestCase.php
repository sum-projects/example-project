<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\CommandBus;
use App\Shared\Application\EventBus;
use App\Shared\Application\QueryBus;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class SharedKernelTestCase extends KernelTestCase
{
    use RunsConsoleCommands;

    protected function commands(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }

    protected function queries(): QueryBus
    {
        return self::getContainer()->get(QueryBus::class);
    }

    protected function events(): EventBus
    {
        return self::getContainer()->get(EventBus::class);
    }

    protected function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    protected function managers(): ManagerRegistry
    {
        return self::getContainer()->get('doctrine');
    }

    protected function service(string $id): object
    {
        $service = self::getContainer()->get($id);

        return $service;
    }

    protected function uuid(): string
    {
        return \Symfony\Component\Uid\Uuid::v7()->toRfc4122();
    }
}
