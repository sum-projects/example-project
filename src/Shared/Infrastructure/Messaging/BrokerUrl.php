<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use InvalidArgumentException;
use SensitiveParameter;

final readonly class BrokerUrl
{
    private const int AMQP_PORT = 5672;

    private const int AMQPS_PORT = 5671;

    /**
     * @param array<int|string, mixed> $query
     */
    private function __construct(
        private string $scheme,
        private string $host,
        private ?int $port,
        private string $login,
        private string $password,
        private string $vhost,
        private array $query,
    ) {
    }

    public static function parse(#[SensitiveParameter] string $url): self
    {
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['scheme'], $parts['host']) || !\in_array($parts['scheme'], ['amqp', 'amqps'], true)) {
            throw new InvalidArgumentException('The broker URL must be an amqp:// or amqps:// URL with a host.');
        }

        parse_str($parts['query'] ?? '', $query);

        return new self(
            $parts['scheme'],
            $parts['host'],
            $parts['port'] ?? null,
            rawurldecode($parts['user'] ?? 'guest'),
            rawurldecode($parts['pass'] ?? 'guest'),
            isset($parts['path']) ? rawurldecode(explode('/', trim($parts['path'], '/'))[0]) : '/',
            $query,
        );
    }

    public function host(): string
    {
        return $this->host;
    }

    public function port(): int
    {
        return $this->port ?? ($this->usesTls() ? self::AMQPS_PORT : self::AMQP_PORT);
    }

    public function vhost(): string
    {
        return $this->vhost;
    }

    public function usesTls(): bool
    {
        return 'amqps' === $this->scheme;
    }

    public function caFile(): ?string
    {
        $caFile = $this->query['cacert'] ?? null;

        return \is_string($caFile) && '' !== $caFile ? $caFile : null;
    }

    public function verifiesPeer(): bool
    {
        $verify = $this->query['verify'] ?? true;

        return filter_var($verify, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * @return array<string, mixed>
     */
    public function connectionCredentials(float $timeoutSeconds): array
    {
        $credentials = [
            'host' => $this->host,
            'port' => $this->port(),
            'login' => $this->login,
            'password' => $this->password,
            'vhost' => $this->vhost,
            'connect_timeout' => $timeoutSeconds,
            'read_timeout' => $timeoutSeconds,
            'write_timeout' => $timeoutSeconds,
        ];

        if ($this->usesTls()) {
            $credentials['verify'] = $this->verifiesPeer();
            if (null !== $this->caFile()) {
                $credentials['cacert'] = $this->caFile();
            }
        }

        return $credentials;
    }
}
