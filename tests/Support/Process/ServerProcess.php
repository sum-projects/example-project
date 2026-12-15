<?php declare(strict_types=1);

namespace App\Tests\Support\Process;

use RuntimeException;

final class ServerProcess
{
    private readonly string $portFile;
    private readonly string $logFile;

    /** @var resource */
    private $process;

    private function __construct(string $mode)
    {
        $this->portFile = tempnam(sys_get_temp_dir(), 'port');
        $this->logFile = tempnam(sys_get_temp_dir(), 'log');
        unlink($this->portFile);

        $process = proc_open([\PHP_BINARY, __DIR__.'/server.php', $mode, $this->portFile, $this->logFile], [], $pipes);
        if (!\is_resource($process)) {
            throw new RuntimeException('The server process did not start.');
        }
        $this->process = $process;

        $deadline = microtime(true) + 5;
        while (!is_file($this->portFile) || '' === file_get_contents($this->portFile)) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('The server process did not listen in time.');
            }
            usleep(10_000);
        }
    }

    public static function redis(): self
    {
        return new self('redis');
    }

    public static function http(): self
    {
        return new self('http');
    }

    public static function resetting(): self
    {
        return new self('reset');
    }

    public function port(): int
    {
        return (int) file_get_contents($this->portFile);
    }

    /**
     * @return list<string>
     */
    public function seen(): array
    {
        $lines = file($this->logFile, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES);

        return false === $lines ? [] : $lines;
    }

    public function __destruct()
    {
        proc_terminate($this->process);
        proc_close($this->process);
        @unlink($this->portFile);
        @unlink($this->logFile);
    }
}
