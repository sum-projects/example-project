<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Redis;

use Symfony\Component\Cache\Adapter\RedisAdapter;

/**
 * The one way the application connects to Redis: the cache pool and the health check both come
 * here, so a URL means the same to both (credentials, rediss://, a query of its own), and the
 * bounds are the same: a second to connect and a second per read. A cache must never cost a request
 * more than that when Redis stalls, and the framework then treats the entry as missing.
 *
 * The bounds are options, not a suffix of the URL, so a URL that already has a query is fine; what
 * its query says wins over them.
 */
final readonly class RedisConnectionFactory
{
    private const array BOUNDS = ['timeout' => 1, 'read_timeout' => 1];

    /**
     * @param bool $lazy connect at the first command, as the cache pool does, not now
     */
    public function create(string $url, bool $lazy = false): object
    {
        return RedisAdapter::createConnection($url, self::BOUNDS + ['lazy' => $lazy]);
    }
}
