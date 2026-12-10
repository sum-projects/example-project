<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\CommandBus;
use App\Shared\Application\EventBus;
use App\Shared\Application\QueryBus;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\Debug\WrappedListener;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\EventListener\StopWorkerOnTimeLimitListener;

/**
 * What the tests of the buses and of the messaging reach for: the buses, the connection, and the
 * console commands run in the process of the test.
 */
abstract class SharedKernelTestCase extends KernelTestCase
{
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

    /**
     * @param array<string, mixed> $input
     */
    protected function console(string $command, array $input = []): CommandTester
    {
        $application = new Application(self::$kernel ?? throw new \LogicException('The kernel is not booted.'));
        $application->setAutoExit(false);

        $tester = new CommandTester($application->find($command));
        $tester->execute($input);

        return $tester;
    }

    /**
     * Runs a worker in this process for a bounded number of messages and a bounded time.
     */
    protected function consume(string $transport, int $limit, int $timeLimit = 30): CommandTester
    {
        try {
            return $this->console('messenger:consume', [
                'receivers' => [$transport],
                '--limit' => $limit,
                '--time-limit' => $timeLimit,
                '--no-reset' => true,
                '--sleep' => 0.05,
            ]);
        } finally {
            $this->removeWorkerLimits();
        }
    }

    /**
     * The command adds its limits as listeners of the kernel's dispatcher, which a second run in
     * the same process would inherit; each run starts without the limits of the runs before it.
     */
    private function removeWorkerLimits(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        foreach ($dispatcher->getListeners() as $eventName => $listeners) {
            foreach ($listeners as $listener) {
                // A dispatcher that traces wraps the listeners it has called.
                $callable = $listener instanceof WrappedListener ? $listener->getWrappedListener() : $listener;
                $object = \is_array($callable) ? $callable[0] : null;
                if ($object instanceof StopWorkerOnMessageLimitListener || $object instanceof StopWorkerOnTimeLimitListener) {
                    $dispatcher->removeListener($eventName, $listener);
                }
            }
        }
    }

    /**
     * A service the tests of the shared kernel register in config/services_test.yaml.
     */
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
