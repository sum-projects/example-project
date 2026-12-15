<?php declare(strict_types=1);

namespace App\Tests\Support\Security;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\ES256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use LogicException;
use Symfony\Component\Clock\Clock;

final class TestTokens
{
    public const string REPRESENTATIVE = '019b0000-0000-7000-8000-000000000a01';
    public const string KEY_ID = 'tests-signing-key';
    public const string GUESSABLE_HMAC_SECRET = 'secret';
    public const int LIFETIME_SECONDS = 300;

    private static ?JWK $key = null;

    /**
     * @return array<string, mixed>
     */
    public static function publicKey(): array
    {
        return array_combine(array_map(strval(...), array_keys(self::key()->toPublic()->all())), self::key()->toPublic()->all());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public static function valid(array $overrides = []): string
    {
        return self::sign(self::claims($overrides));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    public static function claims(array $overrides = []): array
    {
        $now = Clock::get()->now()->getTimestamp();
        $claims = array_replace([
            'iss' => self::environment('OIDC_ISSUER'),
            'aud' => [self::environment('OIDC_AUDIENCE')],
            'sub' => self::REPRESENTATIVE,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + self::LIFETIME_SECONDS,
        ], $overrides);

        return array_filter($claims, static fn (mixed $claim): bool => null !== $claim);
    }

    /**
     * @param array<string, mixed> $claims
     */
    public static function sign(array $claims, string $algorithm = 'ES256', string $keyId = self::KEY_ID): string
    {
        return match ($algorithm) {
            'ES256' => self::signWithEs256($claims, self::key(), $keyId),
            'none' => self::encode(['alg' => 'none', 'typ' => 'JWT'], $claims).'.',
            'HS256' => self::signWithHmac($claims, $keyId),
            default => throw new LogicException(\sprintf('The tests cannot sign with %s.', $algorithm)),
        };
    }

    /**
     * @param array<string, mixed> $claims
     */
    public static function signedByAnotherKey(array $claims, string $keyId = self::KEY_ID): string
    {
        $stranger = JWKFactory::createECKey('P-256', ['use' => 'sig', 'alg' => 'ES256', 'kid' => $keyId]);

        return self::signWithEs256($claims, $stranger, $keyId);
    }

    public static function withTamperedPayload(string $token, string $claim, mixed $value): string
    {
        [$header, $payload, $signature] = explode('.', $token);
        $claims = json_decode(self::base64UrlDecode($payload), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($claims));
        $claims[$claim] = $value;

        return $header.'.'.self::base64UrlEncode(json_encode($claims, \JSON_THROW_ON_ERROR)).'.'.$signature;
    }

    public static function withTamperedSignature(string $token): string
    {
        [$header, $payload, $signature] = explode('.', $token);
        $flipped = 'A' === $signature[0] ? 'B' : 'A';

        return $header.'.'.$payload.'.'.$flipped.substr($signature, 1);
    }

    /**
     * @return array<string, mixed>
     */
    public static function claimsOf(string $token): array
    {
        $segments = explode('.', $token);
        $claims = json_decode(self::base64UrlDecode($segments[1] ?? ''), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($claims));

        return array_combine(array_map(strval(...), array_keys($claims)), $claims);
    }

    /**
     * @return array<string, mixed>
     */
    public static function headerOf(string $token): array
    {
        $header = json_decode(self::base64UrlDecode(explode('.', $token)[0]), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($header));

        return array_combine(array_map(strval(...), array_keys($header)), $header);
    }

    private static function key(): JWK
    {
        return self::$key ??= JWKFactory::createECKey('P-256', ['use' => 'sig', 'alg' => 'ES256', 'kid' => self::KEY_ID]);
    }

    /**
     * @param array<string, mixed> $claims
     */
    private static function signWithEs256(array $claims, JWK $key, string $keyId): string
    {
        $jws = new JWSBuilder(new AlgorithmManager([new ES256()]))
            ->create()
            ->withPayload(json_encode($claims, \JSON_THROW_ON_ERROR))
            ->addSignature($key, ['alg' => 'ES256', 'typ' => 'JWT', 'kid' => $keyId])
            ->build();

        return new CompactSerializer()->serialize($jws, 0);
    }

    /**
     * @param array<string, mixed> $claims
     */
    private static function signWithHmac(array $claims, string $keyId): string
    {
        $signingInput = self::encode(['alg' => 'HS256', 'typ' => 'JWT', 'kid' => $keyId], $claims);

        return $signingInput.'.'.self::base64UrlEncode(hash_hmac('sha256', $signingInput, self::GUESSABLE_HMAC_SECRET, true));
    }

    /**
     * @param array<string, mixed> $header
     * @param array<string, mixed> $claims
     */
    private static function encode(array $header, array $claims): string
    {
        return self::base64UrlEncode(json_encode($header, \JSON_THROW_ON_ERROR)).'.'.self::base64UrlEncode(json_encode($claims, \JSON_THROW_ON_ERROR));
    }

    private static function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $text): string
    {
        return self::decoded(strtr($text, '-_', '+/'));
    }

    private static function decoded(string $base64): string
    {
        $bytes = base64_decode($base64, true);

        return false === $bytes ? throw new LogicException('The segment is not base64url.') : $bytes;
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
