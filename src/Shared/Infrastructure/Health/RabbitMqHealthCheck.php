<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Health;

use AMQPConnection;
use AMQPConnectionException;
use AMQPException;
use App\Shared\Infrastructure\Messaging\BrokerUrl;
use InvalidArgumentException;
use Override;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

final readonly class RabbitMqHealthCheck implements HealthCheck
{
    private const int TIMEOUT_SECONDS = 1;

    private const string PROTOCOL_HEADER = "AMQP\x00\x00\x09\x01";

    public function __construct(
        #[SensitiveParameter]
        private string $rabbitMqUrl,
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'rabbitmq';
    }

    #[Override]
    public function isRequired(): bool
    {
        return false;
    }

    #[Override]
    public function check(): HealthStatus
    {
        try {
            $url = BrokerUrl::parse($this->rabbitMqUrl);
            $this->assertBrokerAnswers($url);

            $connection = new AMQPConnection($url->connectionCredentials(self::TIMEOUT_SECONDS));
            $connection->connect();
            $connection->disconnect();
        } catch (AMQPException|InvalidArgumentException $exception) {
            $this->logger->warning('The RabbitMQ health check failed.', ['exception' => $exception]);

            return HealthStatus::Fail;
        }

        return HealthStatus::Ok;
    }

    private function assertBrokerAnswers(BrokerUrl $url): void
    {
        $socket = @stream_socket_client(
            \sprintf('%s://%s:%d', $url->usesTls() ? 'tls' : 'tcp', $url->host(), $url->port()),
            $errorCode,
            $errorMessage,
            self::TIMEOUT_SECONDS,
            \STREAM_CLIENT_CONNECT,
            $this->streamContext($url),
        );
        if (false === $socket) {
            throw new AMQPConnectionException(\sprintf('The broker cannot be reached: %s', $errorMessage));
        }

        try {
            stream_set_timeout($socket, self::TIMEOUT_SECONDS);
            @fwrite($socket, self::PROTOCOL_HEADER);
            $answer = @fread($socket, 1);
        } finally {
            fclose($socket);
        }

        if (false === $answer || '' === $answer) {
            throw new AMQPConnectionException('The broker accepted the connection and did not answer, or reset it.');
        }
    }

    /**
     * @return resource
     */
    private function streamContext(BrokerUrl $url)
    {
        if (!$url->usesTls()) {
            return stream_context_create();
        }

        $tls = [
            'peer_name' => $url->host(),
            'verify_peer' => $url->verifiesPeer(),
            'verify_peer_name' => $url->verifiesPeer(),
        ];
        if (null !== $url->caFile()) {
            $tls['cafile'] = $url->caFile();
        }

        return stream_context_create(['ssl' => $tls]);
    }
}
