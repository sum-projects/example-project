<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Tls;

use AMQPException;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use App\Tests\Support\Tls\BackingServices;
use App\Tests\Support\Tls\ThrowawayAuthority;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Exception\InvalidArgumentException as CacheInvalidArgumentException;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\Connection as TransportConnection;

final class ApplicationConnectionsAreVerifiedTest extends KernelTestCase
{
    public function test_the_doctrine_connection_of_the_application_is_encrypted(): void
    {
        $encrypted = $this->doctrine()->fetchOne('SELECT ssl FROM pg_stat_ssl WHERE pid = pg_backend_pid()');

        self::assertTrue($encrypted);
    }

    public function test_the_doctrine_connection_of_the_application_asks_for_verify_full_against_the_authority(): void
    {
        $params = $this->doctrine()->getParams();

        self::assertSame('verify-full', $params['sslmode'] ?? null);
        self::assertSame(BackingServices::authorityFile(), $params['sslrootcert'] ?? null);
    }

    public function test_a_connection_built_from_the_parameters_of_the_application_connects(): void
    {
        $connection = $this->doctrine()->getDriver()->connect($this->parameters());

        self::assertSame(1, $connection->query('SELECT 1')->fetchOne());
    }

    public function test_a_connection_built_from_the_parameters_of_the_application_with_another_authority_is_refused(): void
    {
        $unrelated = ThrowawayAuthority::create();
        $params = ['sslrootcert' => $unrelated->certificateFile()] + $this->parameters();

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/certificate verify failed/i');

        $this->doctrine()->getDriver()->connect($params);
    }

    public function test_the_messenger_transport_connects_with_the_url_of_the_application(): void
    {
        $channel = TransportConnection::fromDsn(BackingServices::url('RABBITMQ_URL'))->channel();

        self::assertTrue($channel->getConnection()->isConnected());
    }

    public function test_the_messenger_transport_refuses_a_broker_that_another_authority_signed(): void
    {
        $unrelated = ThrowawayAuthority::create();
        $dsn = BackingServices::withAuthority(BackingServices::url('RABBITMQ_URL'), $unrelated->certificateFile());

        $this->expectException(AMQPException::class);

        TransportConnection::fromDsn($dsn)->channel();
    }

    public function test_the_messenger_transport_refuses_a_broker_reached_by_a_name_its_certificate_does_not_carry(): void
    {
        $dsn = BackingServices::withHost(BackingServices::url('RABBITMQ_URL'), BackingServices::addressOf('rabbitmq'));

        $this->expectException(AMQPException::class);

        TransportConnection::fromDsn($dsn)->channel();
    }

    public function test_the_redis_connection_of_the_application_refuses_a_server_that_another_authority_signed(): void
    {
        $unrelated = ThrowawayAuthority::create();
        $url = BackingServices::withAuthority(BackingServices::url('REDIS_URL'), $unrelated->certificateFile());

        $this->expectException(CacheInvalidArgumentException::class);

        new RedisConnectionFactory()->create($url);
    }

    /**
     * @return array{driver: 'pdo_pgsql', host: string, port: int, user: string, password: string, dbname: string, sslmode: string, sslrootcert: string}
     */
    private function parameters(): array
    {
        /** @var array{driver: 'pdo_pgsql', host: string, port: int, user: string, password: string, dbname: string, sslmode: string, sslrootcert: string} $params */
        $params = $this->doctrine()->getParams();

        return $params;
    }

    private function doctrine(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
