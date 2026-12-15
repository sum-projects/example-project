<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Tls;

use AMQPConnectionException;
use App\Tests\Support\Tls\BackingServices;
use App\Tests\Support\Tls\ThrowawayAuthority;
use PDOException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Exception\InvalidArgumentException as CacheInvalidArgumentException;

final class UnrelatedAuthorityIsRefusedTest extends TestCase
{
    private ThrowawayAuthority $unrelated;

    protected function setUp(): void
    {
        $this->unrelated = ThrowawayAuthority::create();
    }

    public function test_postgresql_is_not_trusted_through_an_authority_that_did_not_sign_its_certificate(): void
    {
        $url = BackingServices::withAuthority(BackingServices::url('DATABASE_URL'), $this->unrelated->certificateFile());

        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/certificate verify failed/i');

        BackingServices::connectToDatabase($url);
    }

    public function test_rabbitmq_is_not_trusted_through_an_authority_that_did_not_sign_its_certificate(): void
    {
        $url = BackingServices::withAuthority(BackingServices::url('RABBITMQ_URL'), $this->unrelated->certificateFile());

        $this->expectException(AMQPConnectionException::class);

        BackingServices::connectToBroker($url);
    }

    public function test_redis_is_not_trusted_through_an_authority_that_did_not_sign_its_certificate(): void
    {
        $url = BackingServices::withAuthority(BackingServices::url('REDIS_URL'), $this->unrelated->certificateFile());

        $this->expectException(CacheInvalidArgumentException::class);

        BackingServices::pingCache($url);
    }

    public function test_elasticsearch_is_not_trusted_through_an_authority_that_did_not_sign_its_certificate(): void
    {
        $failure = BackingServices::searchFailure(BackingServices::url('ELASTICSEARCH_URL'), $this->unrelated->certificateFile());

        self::assertStringContainsString('Psr18NetworkException', $failure);
        self::assertStringContainsString('SSL certificate problem', $failure);
    }

    public function test_keycloak_is_not_trusted_through_an_authority_that_did_not_sign_its_certificate(): void
    {
        $failure = BackingServices::identityProviderFailure(BackingServices::identityProviderUrl(), $this->unrelated->certificateFile());

        self::assertStringContainsString('SSL certificate problem', $failure);
    }
}
