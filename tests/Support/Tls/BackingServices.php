<?php declare(strict_types=1);

namespace App\Tests\Support\Tls;

use AMQPConnection;
use App\Shared\Infrastructure\Elasticsearch\ElasticsearchClientFactory;
use App\Shared\Infrastructure\Messaging\BrokerUrl;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use App\Shared\Infrastructure\Telemetry\HttpClient\TracingHttpClientFactory;
use LogicException;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use PDO;
use Redis;
use Symfony\Component\HttpClient\HttpClient;
use Throwable;

final class BackingServices
{
    public static function url(string $variable): string
    {
        $url = $_SERVER[$variable] ?? null;
        if (!\is_string($url) || '' === $url) {
            throw new LogicException(\sprintf('%s is not defined.', $variable));
        }

        return $url;
    }

    public static function authorityFile(): string
    {
        return self::url('ELASTICSEARCH_CA_FILE');
    }

    public static function withHost(string $url, string $host): string
    {
        return preg_replace('~@[^:/?]+~', '@'.$host, $url, 1) ?? throw new LogicException('The URL has no host.');
    }

    public static function withPassword(string $url, string $password): string
    {
        return preg_replace('~//([^:/@]+):[^@]*@~', '//$1:'.$password.'@', $url, 1) ?? throw new LogicException('The URL has no password.');
    }

    public static function withAuthority(string $url, string $caFile): string
    {
        return str_replace(self::authorityFile(), $caFile, $url);
    }

    public static function addressOf(string $service): string
    {
        $address = gethostbyname($service);
        if ($address === $service) {
            throw new LogicException(\sprintf('The host %s does not resolve.', $service));
        }

        return $address;
    }

    public static function connectToDatabase(string $url): void
    {
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['host'], $parts['user'], $parts['path'])) {
            throw new LogicException('The database URL is incomplete.');
        }
        parse_str($parts['query'] ?? '', $query);

        $dsn = \sprintf('pgsql:host=%s;port=%d;dbname=%s', $parts['host'], $parts['port'] ?? 5432, ltrim($parts['path'], '/'));
        foreach (['sslmode', 'sslrootcert'] as $option) {
            if (isset($query[$option]) && \is_string($query[$option])) {
                $dsn .= \sprintf(';%s=%s', $option, $query[$option]);
            }
        }

        $pdo = new PDO($dsn, rawurldecode($parts['user']), rawurldecode($parts['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
        $pdo->query('SELECT 1');
    }

    public static function connectToBroker(string $url): void
    {
        $connection = new AMQPConnection(BrokerUrl::parse($url)->connectionCredentials(3.0));
        $connection->connect();
        $connection->disconnect();
    }

    public static function pingCache(string $url): void
    {
        $redis = new RedisConnectionFactory()->create($url);
        if (!$redis instanceof Redis) {
            throw new LogicException('The URL does not describe a single Redis server.');
        }

        try {
            $redis->ping();
        } finally {
            $redis->close();
        }
    }

    public static function askSearch(string $url, string $caFile): void
    {
        new ElasticsearchClientFactory(new TracingHttpClientFactory(new NoopTracerProvider()->getTracer('tests')))
            ->create($url, $caFile, 3.0)
            ->info();
    }

    public static function searchFailure(string $url, string $caFile): string
    {
        try {
            self::askSearch($url, $caFile);
        } catch (Throwable $exception) {
            $messages = [];
            for ($current = $exception; null !== $current; $current = $current->getPrevious()) {
                $messages[] = $current::class.': '.$current->getMessage();
            }

            return implode("\n", $messages);
        }

        throw new LogicException('The request to Elasticsearch succeeded.');
    }

    public static function refusedConnectionCode(string $host, int $port): ?int
    {
        $socket = @stream_socket_client(\sprintf('tcp://%s:%d', $host, $port), $errorCode, $errorMessage, 2.0);
        if (false !== $socket) {
            fclose($socket);

            return null;
        }

        return $errorCode;
    }

    public static function identityProviderUrl(): string
    {
        return self::url('OIDC_DISCOVERY_URL').'.well-known/openid-configuration';
    }

    public static function identityProviderAuthority(): string
    {
        return self::url('OIDC_CA_FILE');
    }

    public static function askIdentityProvider(string $url, string $caFile): int
    {
        return HttpClient::create(['cafile' => $caFile, 'timeout' => 3, 'max_duration' => 5, 'max_redirects' => 0])->request('GET', $url)->getStatusCode();
    }

    public static function identityProviderFailure(string $url, string $caFile): string
    {
        try {
            self::askIdentityProvider($url, $caFile);
        } catch (Throwable $exception) {
            return $exception::class.': '.$exception->getMessage();
        }

        throw new LogicException('The request to the identity provider succeeded.');
    }
}
