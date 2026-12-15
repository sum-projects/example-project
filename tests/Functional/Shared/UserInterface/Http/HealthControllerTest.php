<?php declare(strict_types=1);

namespace App\Tests\Functional\Shared\UserInterface\Http;

use App\Tests\Support\OverridesEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    use OverridesEnvironment;

    public function test_the_health_endpoint_reports_ok_when_every_service_answers(): void
    {
        $client = self::createClient();

        $client->request('GET', '/health');

        $response = $client->getResponse();
        self::assertResponseStatusCodeSame(200);
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame(
            '{"status":"ok","checks":{"database":"ok","redis":"ok","elasticsearch":"ok","rabbitmq":"ok","identity_provider":"ok"}}',
            $response->getContent(),
        );
    }

    #[DataProvider('optionalServices')]
    public function test_the_health_endpoint_reports_degraded_when_an_optional_service_cannot_be_reached(
        string $variable,
        string $expectedBody,
    ): void {
        $this->pointAtClosedPort($variable);
        $client = self::createClient();

        $client->request('GET', '/health');

        $response = $client->getResponse();
        self::assertResponseStatusCodeSame(200);
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame($expectedBody, $response->getContent());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function optionalServices(): iterable
    {
        yield 'redis' => [
            'REDIS_URL',
            '{"status":"degraded","checks":{"database":"ok","redis":"fail","elasticsearch":"ok","rabbitmq":"ok","identity_provider":"ok"}}',
        ];
        yield 'elasticsearch' => [
            'ELASTICSEARCH_URL',
            '{"status":"degraded","checks":{"database":"ok","redis":"ok","elasticsearch":"fail","rabbitmq":"ok","identity_provider":"ok"}}',
        ];
        yield 'rabbitmq' => [
            'RABBITMQ_URL',
            '{"status":"degraded","checks":{"database":"ok","redis":"ok","elasticsearch":"ok","rabbitmq":"fail","identity_provider":"ok"}}',
        ];
        yield 'identity provider' => [
            'OIDC_DISCOVERY_URL',
            '{"status":"degraded","checks":{"database":"ok","redis":"ok","elasticsearch":"ok","rabbitmq":"ok","identity_provider":"fail"}}',
        ];
    }

    public function test_the_health_endpoint_answers_503_when_the_database_cannot_be_reached(): void
    {
        $this->pointAtClosedPort('DATABASE_URL');
        $client = self::createClient();

        $client->request('GET', '/health');

        $response = $client->getResponse();
        self::assertResponseStatusCodeSame(503);
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame(
            '{"status":"fail","checks":{"database":"fail","redis":"ok","elasticsearch":"ok","rabbitmq":"ok","identity_provider":"ok"}}',
            $response->getContent(),
        );
    }

    public function test_the_health_endpoint_never_exposes_the_cause_of_a_failure(): void
    {
        $this->pointAtClosedPort('DATABASE_URL');
        $this->pointAtClosedPort('REDIS_URL');
        $this->pointAtClosedPort('ELASTICSEARCH_URL');
        $this->pointAtClosedPort('RABBITMQ_URL');
        $this->pointAtClosedPort('OIDC_DISCOVERY_URL');
        $client = self::createClient();

        $client->request('GET', '/health');

        $content = (string) $client->getResponse()->getContent();
        foreach (['Exception', 'SQLSTATE', 'refused', '127.0.0.1', 'database:5432', 'ChangeMe'] as $leak) {
            self::assertStringNotContainsString($leak, $content);
        }
        self::assertSame(
            '{"status":"fail","checks":{"database":"fail","redis":"fail","elasticsearch":"fail","rabbitmq":"fail","identity_provider":"fail"}}',
            $content,
        );
    }
}
