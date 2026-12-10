<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Health;

use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Exception\CacheException;
use Symfony\Component\Cache\Exception\InvalidArgumentException;

final readonly class RedisHealthCheck implements HealthCheck
{
    public function __construct(
        private string $redisUrl,
        private LoggerInterface $logger,
        private RedisConnectionFactory $connections = new RedisConnectionFactory(),
    ) {
    }

    #[\Override]
    public function name(): string
    {
        return 'redis';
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
            // The connection is made as the cache pool makes it, so that credentials, TLS (rediss://),
            // a query in the URL and the one-second bounds mean here what they mean there.
            $redis = $this->connections->create($this->redisUrl);
            if (!$redis instanceof \Redis) {
                throw new \RedisException('REDIS_URL does not describe a single Redis server.');
            }

            $redis->ping();
            $redis->close();
        } catch (\RedisException|InvalidArgumentException|CacheException $exception) {
            $this->logger->warning('The Redis health check failed.', ['exception' => $exception]);

            return HealthStatus::Fail;
        }

        return HealthStatus::Ok;
    }
}
