<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Health;

use AMQPException;
use App\Shared\Infrastructure\Health\HealthStatus;
use App\Shared\Infrastructure\Health\RabbitMqHealthCheck;
use App\Tests\Support\Logging\ReadsApplicationLogs;
use App\Tests\Support\Process\ServerProcess;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\SilentServer;
use App\Tests\Support\Tls\BackingServices;
use App\Tests\Support\Tls\ThrowawayAuthority;
use ErrorException;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RabbitMqHealthCheckTest extends KernelTestCase
{
    use ReadsApplicationLogs;

    private const string SECRET = 'a-password-that-must-not-leak';

    public function test_rabbitmq_is_healthy_when_a_connection_can_be_opened(): void
    {
        $check = new RabbitMqHealthCheck($this->url(), new RecordingLogger());

        self::assertSame(HealthStatus::Ok, $check->check());
    }

    public function test_rabbitmq_is_unhealthy_when_nothing_listens_on_its_port(): void
    {
        $check = new RabbitMqHealthCheck('amqp://app:app@127.0.0.1:1/app', new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_rabbitmq_is_unhealthy_and_the_check_gives_up_quickly_when_it_never_answers(): void
    {
        $server = SilentServer::listen();
        $check = new RabbitMqHealthCheck('amqp://app:app@127.0.0.1:'.$server->port().'/app', new RecordingLogger());

        $start = hrtime(true);
        $status = $check->check();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame(HealthStatus::Fail, $status);
        self::assertLessThan(2.5, $seconds);
    }

    public function test_rabbitmq_is_unhealthy_when_the_server_accepts_the_connection_and_resets_it(): void
    {
        $server = ServerProcess::resetting();
        $check = new RabbitMqHealthCheck('amqp://app:app@127.0.0.1:'.$server->port().'/app', new RecordingLogger());

        $start = hrtime(true);
        $status = $check->check();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame(HealthStatus::Fail, $status);
        self::assertLessThan(2.5, $seconds);
    }

    public function test_a_reset_connection_is_no_exception_even_when_notices_are_turned_into_exceptions(): void
    {
        $server = ServerProcess::resetting();
        $check = new RabbitMqHealthCheck('amqp://app:app@127.0.0.1:'.$server->port().'/app', new RecordingLogger());
        $this->turnNoticesAndWarningsIntoExceptionsLikeTheDebugKernel();

        try {
            $status = $check->check();
        } finally {
            restore_error_handler();
        }

        self::assertSame(HealthStatus::Fail, $status);
    }

    public function test_rabbitmq_is_unhealthy_when_it_refuses_the_credentials(): void
    {
        $url = BackingServices::withPassword($this->url(), 'not-the-password');

        $check = new RabbitMqHealthCheck($url, new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_a_failed_rabbitmq_check_is_logged_with_its_cause(): void
    {
        $logger = new RecordingLogger();

        new RabbitMqHealthCheck('amqp://app:app@127.0.0.1:1/app', $logger)->check();

        self::assertCount(1, $logger->records);
        self::assertSame(LogLevel::WARNING, $logger->records[0]['level']);
        self::assertInstanceOf(AMQPException::class, $logger->records[0]['context']['exception'] ?? null);
    }

    public function test_rabbitmq_is_unhealthy_when_its_certificate_is_not_signed_by_the_authority_the_url_names(): void
    {
        $unrelated = ThrowawayAuthority::create();
        $url = BackingServices::withAuthority($this->url(), $unrelated->certificateFile());

        $check = new RabbitMqHealthCheck($url, new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_rabbitmq_is_unhealthy_when_its_certificate_does_not_carry_the_name_it_is_reached_by(): void
    {
        $url = BackingServices::withHost($this->url(), BackingServices::addressOf('rabbitmq'));

        $check = new RabbitMqHealthCheck($url, new RecordingLogger());

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_rabbitmq_is_unhealthy_and_the_check_gives_up_quickly_when_it_never_completes_the_tls_handshake(): void
    {
        $server = SilentServer::listen();
        $url = BackingServices::withHost($this->url(), '127.0.0.1');
        $url = preg_replace('~:5671/~', ':'.$server->port().'/', $url) ?? '';
        $check = new RabbitMqHealthCheck($url, new RecordingLogger());

        $start = hrtime(true);
        $status = $check->check();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame(HealthStatus::Fail, $status);
        self::assertLessThan(1.5, $seconds);
    }

    public function test_a_failed_rabbitmq_check_does_not_log_the_password(): void
    {
        $url = BackingServices::withPassword(BackingServices::withHost($this->url(), '127.0.0.1'), self::SECRET);
        $url = preg_replace('~:5671/~', ':1/', $url) ?? '';

        new RabbitMqHealthCheck($url, $this->applicationLogger())->check();

        self::assertNotSame('', $this->capturedLogs()->everythingWritten());
        self::assertStringNotContainsString(self::SECRET, $this->capturedLogs()->everythingWritten());
    }

    public function test_rabbitmq_is_an_optional_check_named_rabbitmq(): void
    {
        $check = new RabbitMqHealthCheck($this->url(), new RecordingLogger());

        self::assertSame('rabbitmq', $check->name());
        self::assertFalse($check->isRequired());
    }

    private function url(): string
    {
        $url = $_SERVER['RABBITMQ_URL'] ?? null;
        self::assertIsString($url);

        return $url;
    }

    private function turnNoticesAndWarningsIntoExceptionsLikeTheDebugKernel(): void
    {
        set_error_handler(static function (int $number, string $message, string $file, int $line): bool {
            if (0 === (error_reporting() & $number)) {
                return false;
            }

            throw new ErrorException($message, 0, $number, $file, $line);
        });
    }
}
