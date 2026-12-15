<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Redis;

use SensitiveParameter;
use Symfony\Component\Cache\Adapter\RedisAdapter;

final readonly class RedisConnectionFactory
{
    private const array BOUNDS = ['timeout' => 1, 'read_timeout' => 1];

    public function create(#[SensitiveParameter] string $url, bool $lazy = false): object
    {
        return RedisAdapter::createConnection($url, self::BOUNDS + ['lazy' => $lazy]);
    }
}
