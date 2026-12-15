<?php declare(strict_types=1);

namespace App\Tests\Support;

use LogicException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\Debug\WrappedListener;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\EventListener\StopWorkerOnTimeLimitListener;

trait RunsConsoleCommands
{
    /**
     * @param array<string, mixed> $input
     */
    protected function console(string $command, array $input = []): CommandTester
    {
        $application = new Application(self::$kernel ?? throw new LogicException('The kernel is not booted.'));
        $application->setAutoExit(false);

        $tester = new CommandTester($application->find($command));
        $tester->execute($input);

        return $tester;
    }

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

    private function removeWorkerLimits(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        foreach ($dispatcher->getListeners() as $eventName => $listeners) {
            foreach ($listeners as $listener) {
                $callable = $listener instanceof WrappedListener ? $listener->getWrappedListener() : $listener;
                $object = \is_array($callable) ? $callable[0] : null;
                if ($object instanceof StopWorkerOnMessageLimitListener || $object instanceof StopWorkerOnTimeLimitListener) {
                    $dispatcher->removeListener($eventName, $listener);
                }
            }
        }
    }
}
