<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Tls;

use AMQPConnectionException;
use App\Tests\Support\Tls\BackingServices;
use PDOException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Exception\InvalidArgumentException as CacheInvalidArgumentException;

final class UnnamedHostIsRefusedTest extends TestCase
{
    public function test_postgresql_is_refused_when_reached_by_an_address_its_certificate_does_not_carry(): void
    {
        $url = BackingServices::withHost(BackingServices::url('DATABASE_URL'), BackingServices::addressOf('database'));

        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/server certificate|does not match|certificate verify/i');

        BackingServices::connectToDatabase($url);
    }

    public function test_rabbitmq_is_refused_when_reached_by_an_address_its_certificate_does_not_carry(): void
    {
        $url = BackingServices::withHost(BackingServices::url('RABBITMQ_URL'), BackingServices::addressOf('rabbitmq'));

        $this->expectException(AMQPConnectionException::class);

        BackingServices::connectToBroker($url);
    }

    public function test_redis_is_refused_when_reached_by_an_address_its_certificate_does_not_carry(): void
    {
        $url = BackingServices::withHost(BackingServices::url('REDIS_URL'), BackingServices::addressOf('redis'));

        $this->expectException(CacheInvalidArgumentException::class);

        BackingServices::pingCache($url);
    }

    public function test_elasticsearch_is_refused_when_reached_by_an_address_its_certificate_does_not_carry(): void
    {
        $url = BackingServices::withHost(BackingServices::url('ELASTICSEARCH_URL'), BackingServices::addressOf('elasticsearch'));

        $failure = BackingServices::searchFailure($url, BackingServices::authorityFile());

        self::assertStringContainsString('Psr18NetworkException', $failure);
        self::assertStringContainsString('no alternative certificate subject name matches', $failure);
    }

    public function test_keycloak_is_refused_when_reached_by_an_address_its_certificate_does_not_carry(): void
    {
        $url = str_replace('//keycloak:', '//'.BackingServices::addressOf('keycloak').':', BackingServices::identityProviderUrl());

        $failure = BackingServices::identityProviderFailure($url, BackingServices::identityProviderAuthority());

        self::assertStringContainsString('no alternative certificate subject name matches', $failure);
    }
}
