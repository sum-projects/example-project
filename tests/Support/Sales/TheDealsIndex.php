<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Symfony\Component\Console\Tester\CommandTester;

trait TheDealsIndex
{
    abstract protected function service(string $id): object;

    /**
     * @param array<string, mixed> $input
     */
    abstract protected function console(string $command, array $input = []): CommandTester;

    protected function recreateTheDealsIndex(): void
    {
        $client = $this->elasticsearch();
        $existing = self::answer($client->indices()->get(['index' => DealsIndex::ALIAS.'*', 'allow_no_indices' => true]));
        foreach (array_keys($existing) as $index) {
            $client->indices()->delete(['index' => $index]);
        }

        $setup = $this->console('shared:search:setup');
        self::assertSame(0, $setup->getStatusCode(), $setup->getDisplay());
    }

    protected function refreshTheDealsIndex(): void
    {
        $this->elasticsearch()->indices()->refresh(['index' => DealsIndex::ALIAS]);
    }

    protected function elasticsearch(): Client
    {
        $client = $this->service(Client::class);
        self::assertInstanceOf(Client::class, $client);

        return $client;
    }

    /**
     * @return array<mixed>
     */
    protected static function answer(mixed $response): array
    {
        self::assertInstanceOf(Elasticsearch::class, $response);

        return $response->asArray();
    }

    protected static function confirmed(mixed $response): bool
    {
        self::assertInstanceOf(Elasticsearch::class, $response);

        return $response->asBool();
    }

    /**
     * @param array<mixed> $document
     */
    protected static function at(array $document, string ...$path): mixed
    {
        $value = $document;
        foreach ($path as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }
}
