<?php declare(strict_types=1);

namespace App\Tests\Support\Security;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;

final class CachedKeys
{
    private static bool $keysOfEarlierRunsAreCleared = false;

    public static function clear(ContainerInterface $container, string $service = 'tests.oidc_discovery_cache'): void
    {
        $pool = $container->get($service);
        \assert($pool instanceof CacheItemPoolInterface);
        $pool->clear();
    }

    public static function clearThoseOfEarlierRuns(ContainerInterface $container): void
    {
        if (self::$keysOfEarlierRunsAreCleared) {
            return;
        }

        self::clear($container);
        self::$keysOfEarlierRunsAreCleared = true;
    }
}
