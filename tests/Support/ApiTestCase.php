<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Shared\Application\UuidFactory;
use App\Tests\Support\Customers\CustomersThroughTheBus;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsThroughTheBus;
use App\Tests\Support\Sales\SalesThroughTheBus;
use App\Tests\Support\Security\CachedKeys;
use App\Tests\Support\Security\TestTokens;
use Doctrine\DBAL\Connection;
use Osteel\OpenApi\Testing\ValidatorBuilder;
use Osteel\OpenApi\Testing\ValidatorInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

abstract class ApiTestCase extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomersThroughTheBus;
    use LeadsThroughTheBus;
    use RunsConsoleCommands;
    use SalesThroughTheBus;

    private const string DOCUMENTED_PATH_PREFIX = '/api/v1/';

    private static ?ValidatorInterface $openApiContract = null;

    private ?string $authorization = null;

    private bool $sendsNoCredentials = false;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(LeadMother::CAPTURED_AT);
        $this->client = self::createClient();
        CachedKeys::clearThoseOfEarlierRuns(self::getContainer());
        $this->keepOneKernelSoTheRolledBackTransactionSpansEveryRequest();
        if ($this->rollsBackEachTest()) {
            $this->connection()->beginTransaction();
        }
    }

    protected function tearDown(): void
    {
        $this->rollBackBeforeTheKernelShutsDown();

        parent::tearDown();
    }

    protected function withoutToken(): void
    {
        $this->sendsNoCredentials = true;
    }

    protected function withToken(string $token): void
    {
        $this->withAuthorization('Bearer '.$token);
    }

    protected function withAuthorization(string $header): void
    {
        $this->authorization = $header;
    }

    protected function clearTheCachedKeys(): void
    {
        CachedKeys::clear(self::getContainer());
    }

    protected function rollsBackEachTest(): bool
    {
        return true;
    }

    /**
     * @param array<string, mixed>|list<mixed>|null $body
     */
    protected function request(string $method, string $uri, ?array $body = null): void
    {
        $this->rawRequest($method, $uri, null === $body ? '' : json_encode($body, \JSON_THROW_ON_ERROR), 'application/json');
    }

    protected function rawRequest(string $method, string $uri, string $content = '', ?string $contentType = 'application/json'): void
    {
        $server = ['HTTP_ACCEPT' => 'application/json'];
        if (!$this->sendsNoCredentials) {
            $server['HTTP_AUTHORIZATION'] = $this->authorization ?? 'Bearer '.TestTokens::valid();
        }
        if (null !== $contentType) {
            $server['CONTENT_TYPE'] = $contentType;
        }

        $contract = $this->openApiContract();
        $this->client->request($method, $uri, server: $server, content: $content);

        $this->assertTheExchangeHonours($contract);
    }

    protected function responseStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function header(string $name): ?string
    {
        return $this->client->getResponse()->headers->get($name);
    }

    protected function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    /**
     * @return array<string, mixed>
     */
    protected function body(): array
    {
        $body = json_decode($this->content(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body, 'The body is a JSON object.');

        return array_combine(array_map(strval(...), array_keys($body)), $body);
    }

    /**
     * @return array<string, mixed>
     */
    protected function problem(int $status): array
    {
        self::assertSame($status, $this->responseStatus(), $this->content());
        self::assertSame('application/problem+json', $this->header('Content-Type'));

        return $this->body();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected static function rows(mixed $list): array
    {
        self::assertIsArray($list);
        $rows = [];
        foreach ($list as $row) {
            self::assertIsArray($row);
            $rows[] = array_combine(array_map(strval(...), array_keys($row)), $row);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $problem
     *
     * @return list<string>
     */
    protected static function violatedProperties(array $problem): array
    {
        return array_map(static fn (array $row): string => \is_string($row['property'] ?? null) ? $row['property'] : '', self::rows($problem['violations'] ?? null));
    }

    protected function commands(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }

    protected function queries(): QueryBus
    {
        return self::getContainer()->get(QueryBus::class);
    }

    protected function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    protected function service(string $id): object
    {
        return self::getContainer()->get($id);
    }

    protected function uuid(): string
    {
        return self::getContainer()->get(UuidFactory::class)->create();
    }

    private function keepOneKernelSoTheRolledBackTransactionSpansEveryRequest(): void
    {
        $this->client->disableReboot();
    }

    private function rollBackBeforeTheKernelShutsDown(): void
    {
        $connection = $this->connection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
    }

    private function assertTheExchangeHonours(ValidatorInterface $contract): void
    {
        $request = $this->client->getRequest();
        $response = $this->client->getResponse();
        $operationPath = $this->documentedPathOf($request);
        if (null === $operationPath) {
            return;
        }

        $contract->validate($response, $operationPath, $request->getMethod());

        if ($response->isSuccessful()) {
            $contract->validate($request, $operationPath, $request->getMethod());
        }
    }

    private function documentedPathOf(Request $request): ?string
    {
        $routeName = $request->attributes->get('_route');
        $routePath = \is_string($routeName)
            ? self::getContainer()->get(RouterInterface::class)->getRouteCollection()->get($routeName)?->getPath()
            : null;

        return null !== $routePath && str_starts_with($routePath, self::DOCUMENTED_PATH_PREFIX) ? $routePath : null;
    }

    private function openApiContract(): ValidatorInterface
    {
        if (null === self::$openApiContract) {
            $this->client->request('GET', '/api/doc.json');
            $description = $this->client->getResponse();
            self::assertSame(Response::HTTP_OK, $description->getStatusCode(), 'The OpenAPI description is served.');
            self::$openApiContract = ValidatorBuilder::fromJsonString((string) $description->getContent())->getValidator();
        }

        return self::$openApiContract;
    }
}
