<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\IdentityProvider;

use App\Tests\Support\Security\KeycloakTokens;
use App\Tests\Support\Security\TestTokens;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

final class KeycloakRealmTest extends TestCase
{
    public function test_the_discovery_document_names_the_configured_issuer(): void
    {
        self::assertSame(self::environment('OIDC_ISSUER'), KeycloakTokens::discoveryDocument()['issuer'] ?? null);
    }

    public function test_the_discovery_document_points_the_keys_at_the_address_the_api_reaches_the_provider_by(): void
    {
        $uri = KeycloakTokens::discoveryDocument()['jwks_uri'] ?? null;

        self::assertIsString($uri);
        self::assertStringStartsWith(self::environment('OIDC_DISCOVERY_URL'), $uri);
    }

    public function test_the_realm_publishes_an_ecdsa_p256_key_for_signatures(): void
    {
        $signing = array_filter(KeycloakTokens::keys(), static fn (array $key): bool => 'sig' === ($key['use'] ?? null) && 'ES256' === ($key['alg'] ?? null));

        self::assertNotSame([], $signing);
        foreach ($signing as $key) {
            self::assertSame('EC', $key['kty'] ?? null);
            self::assertSame('P-256', $key['crv'] ?? null);
        }
    }

    public function test_the_realm_signs_its_access_tokens_with_es256_under_a_published_key(): void
    {
        $token = KeycloakTokens::tokenOfTheTools();

        $header = TestTokens::headerOf($token);
        self::assertSame('ES256', $header['alg'] ?? null);
        self::assertContains($header['kid'] ?? null, array_column(KeycloakTokens::keys(), 'kid'));
    }

    public function test_a_token_requested_inside_the_network_carries_the_issuer_of_the_frontend_url(): void
    {
        $claims = TestTokens::claimsOf(KeycloakTokens::tokenOfTheTools());

        self::assertSame(self::environment('OIDC_ISSUER'), $claims['iss'] ?? null);
    }

    public function test_the_audience_of_a_token_asked_with_the_api_scope_is_the_api_alone(): void
    {
        $claims = TestTokens::claimsOf(KeycloakTokens::tokenOfTheTools());

        self::assertSame([self::environment('OIDC_AUDIENCE')], (array) ($claims['aud'] ?? null));
    }

    public function test_a_token_asked_without_the_api_scope_is_not_for_the_api(): void
    {
        $claims = TestTokens::claimsOf(KeycloakTokens::tokenOfTheTools(null));

        self::assertNotContains(self::environment('OIDC_AUDIENCE'), (array) ($claims['aud'] ?? []));
    }

    public function test_the_subject_of_the_tools_is_the_fixed_service_account(): void
    {
        $claims = TestTokens::claimsOf(KeycloakTokens::tokenOfTheTools());

        self::assertSame(KeycloakTokens::SERVICE_ACCOUNT, $claims['sub'] ?? null);
    }

    public function test_an_access_token_lives_five_minutes(): void
    {
        $claims = TestTokens::claimsOf(KeycloakTokens::tokenOfTheTools());

        self::assertIsInt($claims['exp'] ?? null);
        self::assertIsInt($claims['iat'] ?? null);
        self::assertSame(300, $claims['exp'] - $claims['iat']);
    }

    public function test_the_tools_are_refused_with_a_wrong_secret(): void
    {
        $this->expectException(ClientExceptionInterface::class);

        KeycloakTokens::tokenOfTheToolsWithSecret('not-the-secret');
    }

    /**
     * @return non-empty-string
     */
    private static function environment(string $name): string
    {
        $value = $_SERVER[$name] ?? null;
        \assert(\is_string($value) && '' !== $value);

        return $value;
    }
}
