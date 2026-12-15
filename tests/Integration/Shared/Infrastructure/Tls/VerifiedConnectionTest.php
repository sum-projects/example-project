<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Tls;

use App\Tests\Support\Tls\BackingServices;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class VerifiedConnectionTest extends TestCase
{
    #[DoesNotPerformAssertions]
    public function test_postgresql_accepts_a_verified_connection_with_the_application_credentials(): void
    {
        BackingServices::connectToDatabase(BackingServices::url('DATABASE_URL'));
    }

    #[DoesNotPerformAssertions]
    public function test_rabbitmq_accepts_a_verified_connection_with_the_application_credentials(): void
    {
        BackingServices::connectToBroker(BackingServices::url('RABBITMQ_URL'));
    }

    #[DoesNotPerformAssertions]
    public function test_redis_accepts_a_verified_connection_with_the_application_credentials(): void
    {
        BackingServices::pingCache(BackingServices::url('REDIS_URL'));
    }

    #[DoesNotPerformAssertions]
    public function test_elasticsearch_accepts_a_verified_connection_with_the_application_credentials(): void
    {
        BackingServices::askSearch(BackingServices::url('ELASTICSEARCH_URL'), BackingServices::authorityFile());
    }

    public function test_keycloak_answers_a_verified_request(): void
    {
        self::assertSame(200, BackingServices::askIdentityProvider(BackingServices::identityProviderUrl(), BackingServices::identityProviderAuthority()));
    }
}
