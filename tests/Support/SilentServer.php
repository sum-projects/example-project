<?php declare(strict_types=1);

namespace App\Tests\Support;

/**
 * A listening socket on the loopback interface that accepts connections and never answers: the
 * way a service behaves when it hangs.
 */
final class SilentServer
{
    /**
     * @param resource $socket
     */
    private function __construct(private $socket, private readonly int $port)
    {
    }

    public static function listen(): self
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if (false === $socket) {
            throw new \RuntimeException(sprintf('Cannot listen: %s (%d).', $errorMessage, $errorCode));
        }

        $name = stream_socket_get_name($socket, false);
        if (false === $name) {
            throw new \RuntimeException('Cannot read the address of the socket.');
        }

        return new self($socket, (int) substr($name, (int) strrpos($name, ':') + 1));
    }

    public function port(): int
    {
        return $this->port;
    }

    public function __destruct()
    {
        if (\is_resource($this->socket)) {
            fclose($this->socket);
        }
    }
}
