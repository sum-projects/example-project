<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Health;

use Psr\Log\LoggerInterface;

final readonly class RabbitMqHealthCheck implements HealthCheck
{
    private const int TIMEOUT_SECONDS = 1;

    // The header a client opens an AMQP 0-9-1 connection with; a broker answers it at once.
    private const string PROTOCOL_HEADER = "AMQP\x00\x00\x09\x01";

    public function __construct(
        private string $rabbitMqUrl,
        private LoggerInterface $logger,
    ) {
    }

    #[\Override]
    public function name(): string
    {
        return 'rabbitmq';
    }

    #[\Override]
    public function isRequired(): bool
    {
        return false;
    }

    #[\Override]
    public function check(): HealthStatus
    {
        try {
            $parts = parse_url($this->rabbitMqUrl);
            if (false === $parts || !isset($parts['host'])) {
                throw new \AMQPConnectionException('RABBITMQ_URL has no host.');
            }

            $port = $parts['port'] ?? 5672;
            $this->assertBrokerAnswers($parts['host'], $port);

            $connection = new \AMQPConnection([
                'host' => $parts['host'],
                'port' => $port,
                'login' => rawurldecode($parts['user'] ?? 'guest'),
                'password' => rawurldecode($parts['pass'] ?? 'guest'),
                'vhost' => isset($parts['path']) ? rawurldecode(ltrim($parts['path'], '/')) : '/',
                'connect_timeout' => self::TIMEOUT_SECONDS,
                'read_timeout' => self::TIMEOUT_SECONDS,
                'write_timeout' => self::TIMEOUT_SECONDS,
            ]);
            $connection->connect();
            $connection->disconnect();
        } catch (\AMQPException $exception) {
            $this->logger->warning('The RabbitMQ health check failed.', ['exception' => $exception]);

            return HealthStatus::Fail;
        }

        return HealthStatus::Ok;
    }

    /**
     * The extension waits 12 seconds for the handshake of a broker that accepts the connection
     * and then stays silent, and no option of it changes that. So the first answer is awaited
     * on a plain socket, where the timeout holds.
     */
    private function assertBrokerAnswers(string $host, int $port): void
    {
        $socket = @stream_socket_client(\sprintf('tcp://%s:%d', $host, $port), $errorCode, $errorMessage, self::TIMEOUT_SECONDS);
        if (false === $socket) {
            throw new \AMQPConnectionException(\sprintf('The broker cannot be reached: %s', $errorMessage));
        }

        try {
            stream_set_timeout($socket, self::TIMEOUT_SECONDS);
            // A broker that resets the connection makes both calls raise a warning, which the debug
            // kernel turns into an exception. The reset is the answer this check looks for.
            @fwrite($socket, self::PROTOCOL_HEADER);
            $answer = @fread($socket, 1);
        } finally {
            fclose($socket);
        }

        if (false === $answer || '' === $answer) {
            throw new \AMQPConnectionException('The broker accepted the connection and did not answer, or reset it.');
        }
    }
}
