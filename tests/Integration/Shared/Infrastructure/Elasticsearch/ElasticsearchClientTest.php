<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Elasticsearch;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ElasticsearchClientTest extends KernelTestCase
{
    public function test_the_client_service_reaches_the_cluster(): void
    {
        $client = self::getContainer()->get(Client::class);

        $response = $client->info();

        self::assertInstanceOf(Elasticsearch::class, $response);
        self::assertSame(200, $response->getStatusCode());
        self::assertArrayHasKey('cluster_name', $response->asArray());
        self::assertArrayHasKey('version', $response->asArray());
    }
}
