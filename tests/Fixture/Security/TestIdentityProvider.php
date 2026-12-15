<?php declare(strict_types=1);

namespace App\Tests\Fixture\Security;

use App\Tests\Support\Security\TestTokens;
use LogicException;
use Override;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

final class TestIdentityProvider implements HttpClientInterface
{
    private const string DISCOVERY_DOCUMENT = '.well-known/openid-configuration';
    private const string KEY_SET = 'protocol/openid-connect/certs';

    /** @var list<array<string, mixed>>|null */
    private static ?array $realmKeys = null;

    private HttpClientInterface $transport;

    public function __construct(
        private readonly string $issuer,
        private readonly string $discoveryUrl,
        private readonly string $authorityFile,
    ) {
        $this->transport = new MockHttpClient($this->answer(...));
    }

    /**
     * @param array<mixed> $options
     */
    #[Override]
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        return $this->transport->request($method, $url, $options);
    }

    #[Override]
    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return $this->transport->stream($responses, $timeout);
    }

    /**
     * @param array<mixed> $options
     */
    #[Override]
    public function withOptions(array $options): static
    {
        $clone = clone $this;
        $clone->transport = $this->transport->withOptions($options);

        return $clone;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function answer(string $method, string $url, array $options): ResponseInterface
    {
        $document = match (true) {
            str_ends_with($url, self::DISCOVERY_DOCUMENT) => ['issuer' => $this->issuer, 'jwks_uri' => $this->discoveryUrl.self::KEY_SET],
            str_ends_with($url, self::KEY_SET) => ['keys' => [...$this->realmKeys(), TestTokens::publicKey()]],
            default => throw new LogicException(\sprintf('The identity provider of the tests does not serve %s.', $url)),
        };

        return new MockResponse(json_encode($document, \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]);
    }

    /**
     * @param array<mixed> $keys
     *
     * @return list<array<string, mixed>>
     */
    private static function asKeys(array $keys): array
    {
        return array_values(array_map(static fn (mixed $key): array => \is_array($key) ? array_combine(array_map(strval(...), array_keys($key)), $key) : [], $keys));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function realmKeys(): array
    {
        if (null !== self::$realmKeys) {
            return self::$realmKeys;
        }

        $realm = HttpClient::create(['cafile' => $this->authorityFile, 'timeout' => 5, 'max_duration' => 10]);
        $discovery = $realm->request('GET', $this->discoveryUrl.self::DISCOVERY_DOCUMENT)->toArray();
        $keySetUri = $discovery['jwks_uri'] ?? null;
        \assert(\is_string($keySetUri));
        $keys = $realm->request('GET', $keySetUri)->toArray()['keys'] ?? null;
        \assert(\is_array($keys));

        return self::$realmKeys = self::asKeys($keys);
    }
}
