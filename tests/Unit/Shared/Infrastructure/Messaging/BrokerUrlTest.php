<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Messaging;

use App\Shared\Infrastructure\Messaging\BrokerUrl;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BrokerUrlTest extends TestCase
{
    public function test_an_amqps_url_is_read_into_its_parts(): void
    {
        $url = BrokerUrl::parse('amqps://app:secret@broker.example:5999/crm?cacert=/etc/ca.crt');

        self::assertSame('broker.example', $url->host());
        self::assertSame(5999, $url->port());
        self::assertSame('crm', $url->vhost());
        self::assertTrue($url->usesTls());
        self::assertSame('/etc/ca.crt', $url->caFile());
    }

    public function test_the_default_port_of_amqps_is_5671(): void
    {
        self::assertSame(5671, BrokerUrl::parse('amqps://broker')->port());
    }

    public function test_the_default_port_of_amqp_is_5672(): void
    {
        self::assertSame(5672, BrokerUrl::parse('amqp://broker')->port());
    }

    public function test_an_amqp_url_does_not_use_tls(): void
    {
        self::assertFalse(BrokerUrl::parse('amqp://broker')->usesTls());
    }

    public function test_the_default_virtual_host_is_the_root_one(): void
    {
        self::assertSame('/', BrokerUrl::parse('amqp://broker')->vhost());
    }

    public function test_an_encoded_virtual_host_is_decoded(): void
    {
        self::assertSame('/', BrokerUrl::parse('amqp://broker/%2f')->vhost());
    }

    public function test_the_login_and_the_password_are_decoded(): void
    {
        $credentials = BrokerUrl::parse('amqp://us%40er:p%40ss%3Aw%2Frd@broker')->connectionCredentials(1.0);

        self::assertSame('us@er', $credentials['login']);
        self::assertSame('p@ss:w/rd', $credentials['password']);
    }

    public function test_the_login_defaults_to_guest(): void
    {
        $credentials = BrokerUrl::parse('amqp://broker')->connectionCredentials(1.0);

        self::assertSame('guest', $credentials['login']);
        self::assertSame('guest', $credentials['password']);
    }

    public function test_a_url_without_a_certificate_authority_has_none(): void
    {
        self::assertNull(BrokerUrl::parse('amqps://broker')->caFile());
    }

    public function test_an_empty_certificate_authority_is_none(): void
    {
        self::assertNull(BrokerUrl::parse('amqps://broker?cacert=')->caFile());
    }

    #[DataProvider('verifyValues')]
    public function test_verification_follows_the_verify_option(string $query, bool $expected): void
    {
        self::assertSame($expected, BrokerUrl::parse('amqps://broker'.$query)->verifiesPeer());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function verifyValues(): iterable
    {
        yield 'absent' => ['', true];
        yield 'false' => ['?verify=false', false];
        yield 'zero' => ['?verify=0', false];
        yield 'off' => ['?verify=off', false];
        yield 'true' => ['?verify=true', true];
        yield 'one' => ['?verify=1', true];
        yield 'an invalid value falls back to verifying' => ['?verify=maybe', true];
    }

    public function test_the_credentials_of_a_tls_connection_carry_the_verification_and_the_authority(): void
    {
        $credentials = BrokerUrl::parse('amqps://app:secret@broker/crm?cacert=/etc/ca.crt')->connectionCredentials(2.5);

        self::assertSame([
            'host' => 'broker',
            'port' => 5671,
            'login' => 'app',
            'password' => 'secret',
            'vhost' => 'crm',
            'connect_timeout' => 2.5,
            'read_timeout' => 2.5,
            'write_timeout' => 2.5,
            'verify' => true,
            'cacert' => '/etc/ca.crt',
        ], $credentials);
    }

    public function test_the_credentials_of_a_tls_connection_without_an_authority_omit_the_key(): void
    {
        $credentials = BrokerUrl::parse('amqps://broker')->connectionCredentials(1.0);

        self::assertArrayNotHasKey('cacert', $credentials);
        self::assertTrue($credentials['verify']);
    }

    public function test_the_credentials_of_a_plain_connection_carry_no_tls_options(): void
    {
        $credentials = BrokerUrl::parse('amqp://broker?cacert=/etc/ca.crt&verify=false')->connectionCredentials(1.0);

        self::assertArrayNotHasKey('verify', $credentials);
        self::assertArrayNotHasKey('cacert', $credentials);
    }

    #[DataProvider('invalidUrls')]
    public function test_a_url_that_is_not_an_amqp_url_with_a_host_is_refused(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);

        BrokerUrl::parse($url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUrls(): iterable
    {
        yield 'another scheme' => ['https://broker'];
        yield 'no scheme' => ['broker:5672'];
        yield 'no host' => ['amqp://'];
        yield 'empty' => [''];
    }
}
