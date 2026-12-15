<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Tls;

use AMQPConnectionException;
use App\Tests\Support\Tls\BackingServices;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Exception\InvalidArgumentException as CacheInvalidArgumentException;

final class PlainTextIsRefusedTest extends TestCase
{
    private const int CONNECTION_REFUSED = 111;

    public function test_postgresql_refuses_a_connection_without_encryption(): void
    {
        $url = str_replace('sslmode=verify-full', 'sslmode=disable', BackingServices::url('DATABASE_URL'));

        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/no encryption|SSL/i');

        BackingServices::connectToDatabase($url);
    }

    public function test_rabbitmq_refuses_a_plain_amqp_connection_on_its_tls_port(): void
    {
        $url = str_replace('amqps://', 'amqp://', BackingServices::url('RABBITMQ_URL'));

        $this->expectException(AMQPConnectionException::class);

        BackingServices::connectToBroker($url);
    }

    public function test_redis_refuses_a_plain_connection_on_its_tls_port(): void
    {
        $url = preg_replace('~^rediss://|\?.*$~', '', BackingServices::url('REDIS_URL'));
        self::assertIsString($url);

        $this->expectException(CacheInvalidArgumentException::class);

        BackingServices::pingCache('redis://'.$url);
    }

    public function test_elasticsearch_refuses_a_plain_http_request(): void
    {
        $url = str_replace('https://', 'http://', BackingServices::url('ELASTICSEARCH_URL'));

        $failure = BackingServices::searchFailure($url, BackingServices::authorityFile());

        self::assertStringContainsString('Psr18NetworkException', $failure);
        self::assertMatchesRegularExpression('/Empty reply|reset|SSL/i', $failure);
    }

    public function test_keycloak_refuses_a_plain_http_request_on_its_tls_port(): void
    {
        $url = str_replace('https://', 'http://', BackingServices::identityProviderUrl());

        $failure = BackingServices::identityProviderFailure($url, BackingServices::identityProviderAuthority());

        self::assertStringContainsString('TransportException', $failure);
    }

    public function test_keycloak_listens_on_no_plain_http_port(): void
    {
        self::assertSame(self::CONNECTION_REFUSED, BackingServices::refusedConnectionCode('keycloak', 8080));
    }

    #[DataProvider('plainTextPortsOfRabbitMq')]
    public function test_rabbitmq_listens_on_no_plain_text_port(int $port): void
    {
        self::assertSame(self::CONNECTION_REFUSED, BackingServices::refusedConnectionCode('rabbitmq', $port));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function plainTextPortsOfRabbitMq(): iterable
    {
        yield 'amqp' => [5672];
        yield 'management' => [15672];
        yield 'prometheus' => [15692];
    }

    #[DataProvider('tlsPortsOfRabbitMq')]
    public function test_rabbitmq_accepts_tcp_connections_on_its_tls_ports(int $port): void
    {
        self::assertNull(BackingServices::refusedConnectionCode('rabbitmq', $port));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function tlsPortsOfRabbitMq(): iterable
    {
        yield 'amqps' => [5671];
        yield 'management' => [15671];
        yield 'prometheus' => [15691];
    }
}
