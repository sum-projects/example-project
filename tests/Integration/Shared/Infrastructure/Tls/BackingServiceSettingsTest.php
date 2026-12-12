<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Tls;

use App\Shared\Infrastructure\Messaging\BrokerUrl;
use App\Tests\Support\Tls\BackingServices;
use PHPUnit\Framework\TestCase;

final class BackingServiceSettingsTest extends TestCase
{
    public function test_the_database_url_asks_for_full_verification_against_an_authority(): void
    {
        $query = $this->queryOf(BackingServices::url('DATABASE_URL'));

        self::assertSame('verify-full', $query['sslmode'] ?? null);
        self::assertIsString($query['sslrootcert'] ?? null);
        self::assertFileIsReadable($query['sslrootcert']);
    }

    public function test_the_broker_url_uses_amqps_with_an_authority_and_keeps_verification_on(): void
    {
        $url = BrokerUrl::parse(BackingServices::url('RABBITMQ_URL'));

        self::assertTrue($url->usesTls());
        self::assertNotNull($url->caFile());
        self::assertFileIsReadable($url->caFile());
        self::assertTrue($url->verifiesPeer());
    }

    public function test_the_redis_url_uses_rediss_with_an_authority_and_keeps_the_peer_checks_on(): void
    {
        $url = BackingServices::url('REDIS_URL');
        $ssl = $this->queryOf($url)['ssl'] ?? null;

        self::assertStringStartsWith('rediss://', $url);
        self::assertIsArray($ssl);
        self::assertIsString($ssl['cafile'] ?? null);
        self::assertFileIsReadable($ssl['cafile']);
        self::assertArrayNotHasKey('verify_peer', $ssl);
        self::assertArrayNotHasKey('verify_peer_name', $ssl);
        self::assertArrayNotHasKey('allow_self_signed', $ssl);
    }

    public function test_the_elasticsearch_url_uses_https_with_credentials(): void
    {
        $parts = parse_url(BackingServices::url('ELASTICSEARCH_URL'));

        self::assertIsArray($parts);
        self::assertSame('https', $parts['scheme'] ?? null);
        self::assertNotSame('', $parts['user'] ?? '');
        self::assertNotSame('', $parts['pass'] ?? '');
    }

    public function test_the_elasticsearch_authority_is_a_readable_file(): void
    {
        self::assertFileIsReadable(BackingServices::authorityFile());
    }

    public function test_every_service_is_verified_against_the_same_authority_in_the_test_environment(): void
    {
        $authority = BackingServices::authorityFile();

        self::assertSame($authority, $this->queryOf(BackingServices::url('DATABASE_URL'))['sslrootcert'] ?? null);
        self::assertSame($authority, BrokerUrl::parse(BackingServices::url('RABBITMQ_URL'))->caFile());
        $ssl = $this->queryOf(BackingServices::url('REDIS_URL'))['ssl'] ?? null;
        self::assertIsArray($ssl);
        self::assertSame($authority, $ssl['cafile'] ?? null);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return $query;
    }
}
