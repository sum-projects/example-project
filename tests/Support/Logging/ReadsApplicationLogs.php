<?php declare(strict_types=1);

namespace App\Tests\Support\Logging;

use LogicException;
use Psr\Log\LoggerInterface;

trait ReadsApplicationLogs
{
    private function capturedLogs(): CapturedLogs
    {
        $logs = $this->applicationService(CapturedLogs::class);
        self::assertInstanceOf(CapturedLogs::class, $logs);

        return $logs;
    }

    private function applicationLogger(): LoggerInterface
    {
        $logger = $this->applicationService('logger');

        return $logger instanceof LoggerInterface ? $logger : throw new LogicException('The container has no logger.');
    }

    private function applicationService(string $id): object
    {
        return self::getContainer()->get($id);
    }
}
