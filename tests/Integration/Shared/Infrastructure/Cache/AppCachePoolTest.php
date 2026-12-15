<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Cache;

use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use Redis;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\RedisAdapter;

final class AppCachePoolTest extends KernelTestCase
{
    private const string KEY = 'tests_cache_app_pool';

    private ?Redis $redis = null;

    protected function tearDown(): void
    {
        foreach ($this->keysOf(self::KEY) as $key) {
            $this->redis()->del($key);
        }
        $this->redis?->close();
        $this->redis = null;

        parent::tearDown();
    }

    public function test_an_item_saved_in_the_app_cache_is_read_back(): void
    {
        $cache = self::getContainer()->get('cache.app');

        $cache->get(self::KEY, static fn (): string => 'stored value');
        $read = $cache->get(self::KEY, static fn (): string => 'recomputed');

        self::assertSame('stored value', $read);
    }

    public function test_the_app_cache_keeps_its_items_on_redis_under_the_prefix_of_the_environment(): void
    {
        $cache = self::getContainer()->get('cache.app');

        $cache->get(self::KEY, static fn (): string => 'stored value');

        $keys = $this->keysOf(self::KEY);
        self::assertCount(1, $keys);
        self::assertSame($this->namespaceFor('test').':'.self::KEY, $keys[0]);
        self::assertNotSame($this->namespaceFor('dev').':'.self::KEY, $keys[0]);
    }

    public function test_the_app_cache_does_not_use_the_filesystem(): void
    {
        $cache = self::getContainer()->get('cache.app');
        $directory = self::getContainer()->getParameter('kernel.cache_dir').'/pools/app';

        $cache->get(self::KEY, static fn (): string => 'stored value');

        $files = glob($directory.'/*');
        self::assertNotFalse($files);
        self::assertSame([], $files);
    }

    private function namespaceFor(string $environment): string
    {
        $seed = 'crm-api/'.$environment.'.'.RedisAdapter::class;

        return substr(str_replace('/', '-', base64_encode(hash('xxh128', 'cache.app'.$seed, true))), 0, 10);
    }

    /**
     * @return list<string>
     */
    private function keysOf(string $key): array
    {
        $found = [];
        $cursor = null;
        do {
            $batch = $this->redis()->scan($cursor, '*'.$key, 100);
            if (\is_array($batch)) {
                array_push($found, ...$batch);
            }
        } while (0 !== $cursor && null !== $cursor);

        return $found;
    }

    private function redis(): Redis
    {
        if (null === $this->redis) {
            $url = $_SERVER['REDIS_URL'] ?? null;
            self::assertIsString($url);
            $redis = new RedisConnectionFactory()->create($url);
            self::assertInstanceOf(Redis::class, $redis);
            $this->redis = $redis;
        }

        return $this->redis;
    }
}
