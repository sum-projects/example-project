<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Redis;

use App\Shared\Infrastructure\Health\HealthStatus;
use App\Shared\Infrastructure\Health\RedisHealthCheck;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use App\Tests\Support\Process\ServerProcess;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\SilentServer;
use PHPUnit\Framework\TestCase;

/**
 * The cache pool and the health check connect through one factory, so a URL means the same to both.
 */
final class RedisConnectionFactoryTest extends TestCase
{
    private const string SELECT = '["SELECT","3"]';

    public function test_a_url_with_credentials_and_a_query_of_its_own_is_understood_by_the_cache_pool_connection(): void
    {
        $server = ServerProcess::redis();

        $connection = new RedisConnectionFactory()->create($this->url($server), lazy: true);
        self::assertInstanceOf(\Redis::class, $connection);
        $connection->ping();

        $this->assertConnectedWithCredentialsToDatabaseThree($server);
    }

    public function test_the_health_check_connects_the_same_way(): void
    {
        $server = ServerProcess::redis();

        $status = new RedisHealthCheck($this->url($server), new RecordingLogger())->check();

        self::assertSame(HealthStatus::Ok, $status);
        $this->assertConnectedWithCredentialsToDatabaseThree($server);
    }

    public function test_a_connection_that_never_answers_is_given_up_within_a_second_or_so_by_default(): void
    {
        $server = SilentServer::listen();
        $check = new RedisHealthCheck('redis://127.0.0.1:'.$server->port().'?dbindex=3', new RecordingLogger());

        $start = hrtime(true);
        $status = $check->check();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame(HealthStatus::Fail, $status);
        self::assertGreaterThan(0.5, $seconds, 'The default read timeout is a second.');
        self::assertLessThan(2.5, $seconds);
    }

    public function test_a_timeout_that_the_url_sets_wins_over_the_default(): void
    {
        $server = SilentServer::listen();
        $check = new RedisHealthCheck('redis://127.0.0.1:'.$server->port().'?read_timeout=0.2', new RecordingLogger());

        $start = hrtime(true);
        $status = $check->check();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame(HealthStatus::Fail, $status);
        self::assertLessThan(0.8, $seconds);
    }

    private function url(ServerProcess $server): string
    {
        return 'redis://us%40er:p%40ss@127.0.0.1:'.$server->port().'?dbindex=3';
    }

    private function assertConnectedWithCredentialsToDatabaseThree(ServerProcess $server): void
    {
        $seen = $server->seen();
        self::assertContains(json_encode(['AUTH', 'us@er', 'p@ss'], \JSON_THROW_ON_ERROR), $seen);
        self::assertContains(self::SELECT, $seen);
    }
}
