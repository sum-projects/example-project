<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Health;

use App\Shared\Infrastructure\Health\HealthStatus;
use App\Shared\Infrastructure\Health\RedisHealthCheck;
use App\Tests\Support\Logging\ReadsApplicationLogs;
use App\Tests\Support\Process\ServerProcess;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\SilentServer;
use App\Tests\Support\Tls\BackingServices;
use App\Tests\Support\Tls\ThrowawayAuthority;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Exception\InvalidArgumentException as CacheInvalidArgumentException;

final class RedisHealthCheckTest extends KernelTestCase
{
    use ReadsApplicationLogs;

    private const string SECRET = 'a-password-that-must-not-leak';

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

    public function test_redis_is_unhealthy_when_its_certificate_is_not_signed_by_the_authority_the_url_names(): void
    {
        $unrelated = ThrowawayAuthority::create();
        $url = BackingServices::withAuthority($this->url(), $unrelated->certificateFile());

        $check = new RedisHealthCheck($url, new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_redis_is_unhealthy_when_its_certificate_does_not_carry_the_name_it_is_reached_by(): void
    {
        $url = BackingServices::withHost($this->url(), BackingServices::addressOf('redis'));

        $check = new RedisHealthCheck($url, new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_a_failed_redis_check_does_not_log_the_password(): void
    {
        $url = BackingServices::withPassword(BackingServices::withHost($this->url(), BackingServices::addressOf('redis')), self::SECRET);

        new RedisHealthCheck($url, $this->applicationLogger())->check();

        self::assertNotSame('', $this->capturedLogs()->everythingWritten());
        self::assertStringNotContainsString(self::SECRET, $this->capturedLogs()->everythingWritten());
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
