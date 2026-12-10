<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Health;

use App\Shared\Infrastructure\Health\HealthStatus;
use App\Shared\Infrastructure\Health\RedisHealthCheck;
use App\Tests\Support\Process\ServerProcess;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\SilentServer;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Exception\InvalidArgumentException as CacheInvalidArgumentException;

final class RedisHealthCheckTest extends KernelTestCase
{
    public function test_redis_is_healthy_when_it_answers_a_ping(): void
    {
        $check = new RedisHealthCheck($this->url(), new RecordingLogger());

        self::assertSame(HealthStatus::Ok, $check->check());
    }

    public function test_redis_is_unhealthy_when_nothing_listens_on_its_port(): void
    {
        $check = new RedisHealthCheck('redis://127.0.0.1:1', new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_redis_is_unhealthy_and_the_check_gives_up_quickly_when_it_never_answers(): void
    {
        $server = SilentServer::listen();
        $check = new RedisHealthCheck('redis://127.0.0.1:'.$server->port(), new RecordingLogger());

        $start = hrtime(true);
        $status = $check->check();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame(HealthStatus::Fail, $status);
        self::assertLessThan(2.5, $seconds);
    }

    public function test_a_failed_redis_check_is_logged_with_its_cause(): void
    {
        $logger = new RecordingLogger();

        new RedisHealthCheck('redis://127.0.0.1:1', $logger)->check();

        self::assertCount(1, $logger->records);
        self::assertSame(LogLevel::WARNING, $logger->records[0]['level']);
        self::assertInstanceOf(CacheInvalidArgumentException::class, $logger->records[0]['context']['exception'] ?? null);
    }

    public function test_url_encoded_credentials_are_decoded_before_they_are_sent(): void
    {
        $server = ServerProcess::redis();
        $check = new RedisHealthCheck('redis://us%40er:p%40ss%3Aw%2Frd@127.0.0.1:'.$server->port(), new RecordingLogger());

        $status = $check->check();

        self::assertSame(HealthStatus::Ok, $status);
        self::assertContains(json_encode(['AUTH', 'us@er', 'p@ss:w/rd'], \JSON_THROW_ON_ERROR), $server->seen());
    }

    public function test_redis_is_an_optional_check_named_redis(): void
    {
        $check = new RedisHealthCheck($this->url(), new RecordingLogger());

        self::assertSame('redis', $check->name());
        self::assertFalse($check->isRequired());
    }

    private function url(): string
    {
        $url = $_SERVER['REDIS_URL'] ?? null;
        self::assertIsString($url);

        return $url;
    }
}
