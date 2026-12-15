<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Health;

use App\Shared\Infrastructure\Health\HealthStatus;
use App\Shared\Infrastructure\Health\IdentityProviderHealthCheck;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\SilentServer;
use App\Tests\Support\Tls\BackingServices;
use App\Tests\Support\Tls\ThrowawayAuthority;
use PHPUnit\Framework\TestCase;

final class IdentityProviderHealthCheckTest extends TestCase
{
    public function test_the_identity_provider_is_healthy_when_it_announces_the_configured_issuer(): void
    {
        self::assertSame(HealthStatus::Ok, $this->check()->check());
    }

    public function test_the_identity_provider_is_unhealthy_when_it_announces_another_issuer(): void
    {
        $check = $this->check(issuer: 'https://localhost:8443/realms/other');

        self::assertSame(HealthStatus::Fail, $check->check());
    }

    public function test_a_mismatch_of_the_issuer_is_logged_with_both_values(): void
    {
        $logger = new RecordingLogger();

        $this->check(issuer: 'https://localhost:8443/realms/other', logger: $logger)->check();

        self::assertCount(1, $logger->records);
        self::assertSame('https://localhost:8443/realms/other', $logger->records[0]['context']['configured'] ?? null);
        self::assertSame(BackingServices::url('OIDC_ISSUER'), $logger->records[0]['context']['announced'] ?? null);
    }

    public function test_the_identity_provider_is_unhealthy_when_nothing_listens_on_its_port(): void
    {
        self::assertSame(HealthStatus::Fail, $this->check(discoveryUrl: 'https://127.0.0.1:1/realms/crm/')->check());
    }

    public function test_the_identity_provider_is_unhealthy_when_a_realm_does_not_exist(): void
    {
        $unknownRealm = str_replace('/realms/crm/', '/realms/nobody/', BackingServices::url('OIDC_DISCOVERY_URL'));

        self::assertSame(HealthStatus::Fail, $this->check(discoveryUrl: $unknownRealm)->check());
    }

    public function test_the_check_gives_up_quickly_when_the_identity_provider_never_answers(): void
    {
        $server = SilentServer::listen();
        $check = $this->check(discoveryUrl: 'http://127.0.0.1:'.$server->port().'/realms/crm/');

        $start = hrtime(true);
        $status = $check->check();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame(HealthStatus::Fail, $status);
        self::assertLessThan(2.5, $seconds);
    }

    public function test_the_identity_provider_is_unhealthy_when_its_certificate_is_not_signed_by_the_authority_it_is_verified_against(): void
    {
        $unrelated = ThrowawayAuthority::create();

        self::assertSame(HealthStatus::Fail, $this->check(caFile: $unrelated->certificateFile())->check());
    }

    public function test_the_identity_provider_is_an_optional_check_named_identity_provider(): void
    {
        self::assertSame('identity_provider', $this->check()->name());
        self::assertFalse($this->check()->isRequired());
    }

    private function check(?string $issuer = null, ?string $discoveryUrl = null, ?string $caFile = null, ?RecordingLogger $logger = null): IdentityProviderHealthCheck
    {
        return new IdentityProviderHealthCheck(
            $discoveryUrl ?? BackingServices::url('OIDC_DISCOVERY_URL'),
            $issuer ?? BackingServices::url('OIDC_ISSUER'),
            $caFile ?? BackingServices::url('OIDC_CA_FILE'),
            $logger ?? new RecordingLogger(),
        );
    }
}
