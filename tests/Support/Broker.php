<?php declare(strict_types=1);

namespace App\Tests\Support;

use AMQPChannel;
use AMQPChannelException;
use AMQPConnection;
use AMQPEnvelope;
use AMQPExchange;
use AMQPQueue;
use AMQPQueueException;
use App\Shared\Infrastructure\Messaging\BrokerUrl;
use LogicException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class Broker
{
    public const string VHOST = 'app_test';

    private readonly AMQPConnection $connection;
    private AMQPChannel $channel;
    private readonly string $managementUrl;
    private readonly string $caFile;

    /** @var array{string, string} */
    private readonly array $credentials;

    public function __construct(?string $url = null)
    {
        $url ??= $_SERVER['RABBITMQ_URL'] ?? null;
        if (!\is_string($url)) {
            throw new LogicException('RABBITMQ_URL is not defined.');
        }

        $broker = BrokerUrl::parse($url);
        $this->managementUrl = \sprintf('https://%s:15671/api', $broker->host());
        $this->caFile = $broker->caFile() ?? throw new LogicException('RABBITMQ_URL names no certificate authority.');
        $this->credentials = $this->loginOf($url);
        $this->connection = new AMQPConnection(['vhost' => self::VHOST, 'connect_timeout' => 3.0, 'read_timeout' => 5.0, 'write_timeout' => 5.0] + $broker->connectionCredentials(5.0));
        $this->connection->connect();
        $this->channel = new AMQPChannel($this->connection);
    }

    public function __destruct()
    {
        if ($this->connection->isConnected()) {
            $this->connection->disconnect();
        }
    }

    public function purge(string $queue): void
    {
        try {
            $this->queue($queue)->purge();
        } catch (AMQPQueueException|AMQPChannelException) {
            $this->channel = new AMQPChannel($this->connection);
        }
    }

    public function take(string $queue, float $seconds = 5.0): ?ReceivedMessage
    {
        $deadline = microtime(true) + $seconds;
        $declared = $this->queue($queue);

        do {
            $envelope = $declared->get(\AMQP_NOPARAM);
            if ($envelope instanceof AMQPEnvelope) {
                $declared->ack($this->tagOf($envelope));

                return new ReceivedMessage($envelope);
            }

            usleep(20_000);
        } while (microtime(true) < $deadline);

        return null;
    }

    public function takeWithoutAnswering(string $queue, float $seconds = 5.0): bool
    {
        $deadline = microtime(true) + $seconds;
        $declared = $this->queue($queue);

        do {
            if ($declared->get(\AMQP_NOPARAM) instanceof AMQPEnvelope) {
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

    public function removeDelayedMessages(): void
    {
        $client = $this->management();
        /** @var list<array{name: string}> $queues */
        $queues = $client->request('GET', $this->managementUrl.'/queues/'.self::VHOST)->toArray();
        foreach ($queues as $queue) {
            if (str_starts_with($queue['name'], 'delay_')) {
                $client->request('DELETE', $this->managementUrl.'/queues/'.self::VHOST.'/'.rawurlencode($queue['name']))->getStatusCode();
            }
        }
    }

    public function messagesWaitingForRetryOrInQueue(string $queue): int
    {
        $client = $this->management();
        /** @var list<array{name: string}> $queues */
        $queues = $client->request('GET', $this->managementUrl.'/queues/'.self::VHOST)->toArray();

        $waiting = 0;
        foreach ($queues as $existing) {
            if ($queue === $existing['name'] || str_starts_with($existing['name'], 'delay_')) {
                $waiting += $this->messageCount($existing['name']);
            }
        }

        return $waiting;
    }

    public function declareClassicQueue(string $name): void
    {
        $queue = new AMQPQueue($this->channel);
        $queue->setName($name);
        $queue->setFlags(\AMQP_DURABLE);
        $queue->declareQueue();
    }

    public function exists(string $kind, string $name): bool
    {
        return 200 === $this->management()
            ->request('GET', \sprintf('%s/%s/%s/%s', $this->managementUrl, $kind, self::VHOST, rawurlencode($name)))
            ->getStatusCode();
    }

    /**
     * @return list<array{destination: string, destination_type: string, routing_key: string}>
     */
    public function bindingsFrom(string $exchange): array
    {
        /** @var list<array{destination: string, destination_type: string, routing_key: string}> $bindings */
        $bindings = $this->management()
            ->request('GET', \sprintf('%s/exchanges/%s/%s/bindings/source', $this->managementUrl, self::VHOST, rawurlencode($exchange)))
            ->toArray();

        return $bindings;
    }

    public function delete(string $kind, string $name): void
    {
        $this->management()
            ->request('DELETE', \sprintf('%s/%s/%s/%s', $this->managementUrl, $kind, self::VHOST, rawurlencode($name)))
            ->getStatusCode();
    }

    public function isEmpty(string $queue): bool
    {
        $declared = $this->queue($queue);
        $envelope = $declared->get(\AMQP_NOPARAM);
        if ($envelope instanceof AMQPEnvelope) {
            $declared->nack($this->tagOf($envelope), \AMQP_REQUEUE);

            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $headers
     */
    public function publish(string $routingKey, string $body, array $headers): void
    {
        $exchange = new AMQPExchange($this->channel);
        $exchange->setName('crm.events');
        $exchange->publish($body, $routingKey, \AMQP_NOPARAM, ['headers' => $headers, 'content_type' => 'application/json', 'delivery_mode' => 2]);
    }

    private function management(): HttpClientInterface
    {
        return HttpClient::create(['auth_basic' => $this->credentials, 'timeout' => 5, 'cafile' => $this->caFile]);
    }

    /**
     * @return array{string, string}
     */
    private function loginOf(string $url): array
    {
        $parts = parse_url($url);
        if (false === $parts) {
            throw new LogicException('RABBITMQ_URL is not a URL.');
        }

        return [rawurldecode($parts['user'] ?? 'guest'), rawurldecode($parts['pass'] ?? 'guest')];
    }

    private function messageCount(string $name): int
    {
        try {
            return $this->queue($name)->declareQueue();
        } catch (AMQPQueueException|AMQPChannelException) {
            $this->channel = new AMQPChannel($this->connection);

            return 0;
        }
    }

    private function tagOf(AMQPEnvelope $envelope): int
    {
        return $envelope->getDeliveryTag() ?? throw new LogicException('The broker gave no delivery tag.');
    }

    private function queue(string $name): AMQPQueue
    {
        $queue = new AMQPQueue($this->channel);
        $queue->setName($name);
        $queue->setFlags(\AMQP_PASSIVE);
        $queue->declareQueue();

        return $queue;
    }
}
