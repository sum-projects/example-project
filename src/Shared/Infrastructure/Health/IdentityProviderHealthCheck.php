<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Health;

use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class IdentityProviderHealthCheck implements HealthCheck
{
    private const float TIMEOUT_SECONDS = 1.0;

    private HttpClientInterface $client;

    public function __construct(
        private string $discoveryUrl,
        private string $issuer,
        string $caFile,
        private LoggerInterface $logger,
    ) {
        $this->client = HttpClient::create([
            'cafile' => $caFile,
            'timeout' => self::TIMEOUT_SECONDS,
            'max_duration' => self::TIMEOUT_SECONDS,
            'max_redirects' => 0,
        ]);
    }

    #[Override]
    public function name(): string
    {
        return 'identity_provider';
    }

    #[Override]
    public function isRequired(): bool
    {
        return false;
    }

    #[Override]
    public function check(): HealthStatus
    {
        try {
            $discovery = $this->client->request('GET', $this->discoveryUrl.'.well-known/openid-configuration')->toArray();
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('The identity provider health check failed.', ['exception' => $exception]);

            return HealthStatus::Fail;
        }

        if ($this->issuer !== ($discovery['issuer'] ?? null)) {
            $this->logger->warning('The identity provider announces another issuer than OIDC_ISSUER.', ['announced' => $discovery['issuer'] ?? null, 'configured' => $this->issuer]);

            return HealthStatus::Fail;
        }

        return HealthStatus::Ok;
    }
}
