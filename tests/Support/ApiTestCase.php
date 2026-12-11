<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadsThroughTheBus;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The tests of a channel over the kernel browser. The browser reboots the kernel before every
 * request, which would drop the connection and the transaction that the test rolls back; here it
 * keeps the kernel, so that the requests and the test see the same database state and the test
 * leaves nothing behind.
 */
abstract class ApiTestCase extends WebTestCase
{
    use ClockSensitiveTrait;
    use LeadsThroughTheBus;

    protected KernelBrowser $client;

    /**
     * Not the trait RollsBackTransaction: it rolls back in an #[After] method, which runs after
     * tearDown(), when getContainer() would boot the kernel again and createClient() of the next
     * test would refuse to boot it a second time.
     */
    protected function tearDown(): void
    {
        $connection = $this->connection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        parent::tearDown();
    }

    protected function setUp(): void
    {
        self::mockTime(LeadMother::CAPTURED_AT);
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->connection()->beginTransaction();
    }

    /**
     * @param array<string, mixed>|list<mixed>|null $body sent as JSON
     */
    protected function request(string $method, string $uri, ?array $body = null): void
    {
        $this->rawRequest($method, $uri, null === $body ? '' : json_encode($body, \JSON_THROW_ON_ERROR), 'application/json');
    }

    protected function rawRequest(string $method, string $uri, string $content = '', ?string $contentType = 'application/json'): void
    {
        $server = ['HTTP_ACCEPT' => 'application/json'];
        if (null !== $contentType) {
            $server['CONTENT_TYPE'] = $contentType;
        }

        $this->client->request($method, $uri, server: $server, content: $content);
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
     * The body of the answer, which must be a JSON object.
     *
     * @return array<string, mixed>
     */
    protected function body(): array
    {
        $body = json_decode($this->content(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return array_combine(array_map(strval(...), array_keys($body)), $body);
    }

    /**
     * Asserts that the answer is the problem details of the status, and returns them.
     *
     * @return array<string, mixed>
     */
    protected function problem(int $status): array
    {
        self::assertSame($status, $this->responseStatus(), $this->content());
        self::assertSame('application/problem+json', $this->header('Content-Type'));

        return $this->body();
    }

    /**
     * The rows of a list in a body, such as the violations of a problem or the items of a page.
     *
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
     * The property of each violation of a problem.
     *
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

    protected function uuid(): string
    {
        return \Symfony\Component\Uid\Uuid::v7()->toRfc4122();
    }
}
