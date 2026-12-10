<?php declare(strict_types=1);

namespace App\Tests\Support;

/**
 * The broker of the test environment as a test sees it: the virtual host app_test, read with the
 * client library and not through Messenger, so that a test sees what is really on the wire.
 */
final class Broker
{
    public const string VHOST = 'app_test';

    private readonly \AMQPConnection $connection;
    private \AMQPChannel $channel;
    private readonly string $managementUrl;

    /** @var array{string, string} */
    private readonly array $credentials;

    public function __construct(?string $url = null)
    {
        $url ??= $_SERVER['RABBITMQ_URL'] ?? null;
        if (!\is_string($url)) {
            throw new \LogicException('RABBITMQ_URL is not defined.');
        }

        $parts = parse_url($url);
        if (false === $parts) {
            throw new \LogicException('RABBITMQ_URL is not a URL.');
        }

        $this->managementUrl = \sprintf('http://%s:15672/api', $parts['host'] ?? 'rabbitmq');
        $this->credentials = [rawurldecode($parts['user'] ?? 'guest'), rawurldecode($parts['pass'] ?? 'guest')];
        $this->connection = new \AMQPConnection([
            'host' => $parts['host'] ?? 'rabbitmq',
            'port' => $parts['port'] ?? 5672,
            'login' => rawurldecode($parts['user'] ?? 'guest'),
            'password' => rawurldecode($parts['pass'] ?? 'guest'),
            'vhost' => self::VHOST,
            'connect_timeout' => 3,
            'read_timeout' => 5,
            'write_timeout' => 5,
        ]);
        $this->connection->connect();
        $this->channel = new \AMQPChannel($this->connection);
    }

    public function __destruct()
    {
        if ($this->connection->isConnected()) {
            $this->connection->disconnect();
        }
    }

    /**
     * Empties a queue that exists; one that does not exist is nothing to empty.
     */
    public function purge(string $queue): void
    {
        try {
            $this->queue($queue)->purge();
        } catch (\AMQPQueueException|\AMQPChannelException) {
            // The queue is not declared yet, and the broker closed the channel for asking.
            $this->channel = new \AMQPChannel($this->connection);
        }
    }

    /**
     * Takes the next message from a queue, waiting up to the given number of seconds, and
     * acknowledges it. Null when there is none.
     */
    public function take(string $queue, float $seconds = 5.0): ?ReceivedMessage
    {
        $deadline = microtime(true) + $seconds;
        $declared = $this->queue($queue);

        do {
            $envelope = $declared->get(\AMQP_NOPARAM);
            if ($envelope instanceof \AMQPEnvelope) {
                $declared->ack($this->tagOf($envelope));

                return new ReceivedMessage($envelope);
            }

            usleep(20_000);
        } while (microtime(true) < $deadline);

        return null;
    }

    /**
     * Takes the next message from a queue and neither acknowledges nor rejects it. The broker hands
     * it out again, marked as redelivered, when the connection that holds it goes away.
     */
    public function takeWithoutAnswering(string $queue, float $seconds = 5.0): bool
    {
        $deadline = microtime(true) + $seconds;
        $declared = $this->queue($queue);

        do {
            if ($declared->get(\AMQP_NOPARAM) instanceof \AMQPEnvelope) {
                return true;
            }

            usleep(20_000);
        } while (microtime(true) < $deadline);

        return false;
    }

    public function disconnect(): void
    {
        if ($this->connection->isConnected()) {
            $this->connection->disconnect();
        }
    }

    /**
     * Removes the queues in which Messenger holds a message back for its retry, with what is in them.
     * A message that is on its way back to a queue when a test ends would reach the next test.
     */
    public function removeDelayedMessages(): void
    {
        $client = \Symfony\Component\HttpClient\HttpClient::create(['auth_basic' => $this->credentials, 'timeout' => 5]);
        /** @var list<array{name: string}> $queues */
        $queues = $client->request('GET', $this->managementUrl.'/queues/'.self::VHOST)->toArray();
        foreach ($queues as $queue) {
            if (str_starts_with($queue['name'], 'delay_')) {
                $client->request('DELETE', $this->managementUrl.'/queues/'.self::VHOST.'/'.rawurlencode($queue['name']))->getStatusCode();
            }
        }
    }

    /**
     * Declares a queue the way another version of the application might have, with arguments that
     * the declaration of the application does not have.
     */
    public function declareClassicQueue(string $name): void
    {
        $queue = new \AMQPQueue($this->channel);
        $queue->setName($name);
        $queue->setFlags(\AMQP_DURABLE);
        $queue->declareQueue();
    }

    public function exists(string $kind, string $name): bool
    {
        return 200 === \Symfony\Component\HttpClient\HttpClient::create(['auth_basic' => $this->credentials, 'timeout' => 5])
            ->request('GET', \sprintf('%s/%s/%s/%s', $this->managementUrl, $kind, self::VHOST, rawurlencode($name)))
            ->getStatusCode();
    }

    /**
     * Removes a queue and an exchange, as an operator would.
     */
    public function delete(string $kind, string $name): void
    {
        \Symfony\Component\HttpClient\HttpClient::create(['auth_basic' => $this->credentials, 'timeout' => 5])
            ->request('DELETE', \sprintf('%s/%s/%s/%s', $this->managementUrl, $kind, self::VHOST, rawurlencode($name)))
            ->getStatusCode();
    }

    /**
     * Whether a queue holds no message right now.
     */
    public function isEmpty(string $queue): bool
    {
        $declared = $this->queue($queue);
        $envelope = $declared->get(\AMQP_NOPARAM);
        if ($envelope instanceof \AMQPEnvelope) {
            $declared->nack($this->tagOf($envelope), \AMQP_REQUEUE);

            return false;
        }

        return true;
    }

    /**
     * Publishes a message to the exchange of the events, as a producer other than the relay would.
     *
     * @param array<string, mixed> $headers
     */
    public function publish(string $routingKey, string $body, array $headers): void
    {
        $exchange = new \AMQPExchange($this->channel);
        $exchange->setName('crm.events');
        $exchange->publish($body, $routingKey, \AMQP_NOPARAM, ['headers' => $headers, 'content_type' => 'application/json', 'delivery_mode' => 2]);
    }

    private function tagOf(\AMQPEnvelope $envelope): int
    {
        return $envelope->getDeliveryTag() ?? throw new \LogicException('The broker gave no delivery tag.');
    }

    private function queue(string $name): \AMQPQueue
    {
        $queue = new \AMQPQueue($this->channel);
        $queue->setName($name);
        // Passive: the queue is declared by shared:messaging:setup, with its own arguments.
        $queue->setFlags(\AMQP_PASSIVE);
        $queue->declareQueue();

        return $queue;
    }
}
