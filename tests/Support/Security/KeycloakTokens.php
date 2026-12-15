<?php declare(strict_types=1);

namespace App\Tests\Support\Security;

use LogicException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class KeycloakTokens
{
    public const string CLIENT = 'crm-tools';
    public const string API_SCOPE = 'crm-api';
    public const string SERVICE_ACCOUNT = '019b0000-0000-7000-8000-000000000c01';

    public static function discoveryUrl(): string
    {
        return self::environment('OIDC_DISCOVERY_URL');
    }

    public static function tokenOfTheTools(?string $scope = self::API_SCOPE): string
    {
        return self::tokenOfTheToolsWithSecret(self::environment('KEYCLOAK_TOOLS_CLIENT_SECRET'), $scope);
    }

    public static function tokenOfTheToolsWithSecret(string $secret, ?string $scope = self::API_SCOPE): string
    {
        $form = ['grant_type' => 'client_credentials', 'client_id' => self::CLIENT, 'client_secret' => $secret];
        if (null !== $scope) {
            $form['scope'] = $scope;
        }

        $token = self::client()->request('POST', self::discoveryUrl().'protocol/openid-connect/token', ['body' => $form])->toArray()['access_token'] ?? null;

        return \is_string($token) ? $token : throw new LogicException('Keycloak issued no access token.');
    }

    /**
     * @return array<string, mixed>
     */
    public static function discoveryDocument(): array
    {
        return self::stringKeyed(self::client()->request('GET', self::discoveryUrl().'.well-known/openid-configuration')->toArray());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function keys(): array
    {
        $uri = self::discoveryDocument()['jwks_uri'] ?? null;
        \assert(\is_string($uri));
        $keys = self::client()->request('GET', $uri)->toArray()['keys'] ?? [];
        \assert(\is_array($keys));

        return array_values(array_map(static fn (mixed $key): array => \is_array($key) ? self::stringKeyed($key) : [], $keys));
    }

    /**
     * @param array<mixed> $array
     *
     * @return array<string, mixed>
     */
    private static function stringKeyed(array $array): array
    {
        return array_combine(array_map(strval(...), array_keys($array)), $array);
    }

    private static function client(): HttpClientInterface
    {
        return HttpClient::create(['cafile' => self::environment('OIDC_CA_FILE'), 'timeout' => 5, 'max_duration' => 10]);
    }

    private static function environment(string $name): string
    {
        $value = $_SERVER[$name] ?? null;
        if (!\is_string($value) || '' === $value) {
            throw new LogicException(\sprintf('%s is not defined.', $name));
        }

        return $value;
    }
}
