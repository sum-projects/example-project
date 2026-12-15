<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api\Security;

use App\Tests\Support\ApiTestCase;
use App\Tests\Support\Security\TestTokens;
use Symfony\Component\Routing\RouterInterface;

final class RoutesAndDescriptionTest extends ApiTestCase
{
    private const array PUBLIC_PATHS = ['/health', '/api/doc.json', '/api/doc'];
    private const string UUID = '019b0000-0000-7000-8000-000000000f01';

    public function test_every_route_of_the_api_refuses_a_request_without_a_token(): void
    {
        $this->withoutToken();
        $checked = [];

        foreach ($this->operations() as [$method, $path]) {
            $this->request($method, $path);

            self::assertSame(401, $this->responseStatus(), \sprintf('%s %s is open.', $method, $path));
            self::assertSame('Bearer realm="crm-api"', $this->header('WWW-Authenticate'), \sprintf('%s %s does not challenge.', $method, $path));
            $checked[] = $method.' '.$path;
        }

        self::assertGreaterThanOrEqual(17, \count($checked), 'The routes of the channel were found.');
    }

    public function test_every_route_of_the_api_refuses_a_forged_token(): void
    {
        $this->withToken(TestTokens::sign(TestTokens::claims(), 'none'));

        foreach ($this->operations() as [$method, $path]) {
            $this->request($method, $path);

            self::assertSame(401, $this->responseStatus(), \sprintf('%s %s accepts a token without a signature.', $method, $path));
        }
    }

    public function test_the_health_endpoint_answers_without_a_token(): void
    {
        $this->withoutToken();

        $this->client->request('GET', '/health');

        self::assertSame(200, $this->responseStatus());
    }

    public function test_the_description_answers_without_a_token(): void
    {
        $this->client->request('GET', '/api/doc.json');

        self::assertSame(200, $this->responseStatus());
        self::assertIsArray($this->body()['paths'] ?? null);
    }

    public function test_the_description_declares_the_bearer_scheme(): void
    {
        $description = $this->description();

        self::assertSame('http', self::within($description, 'components', 'securitySchemes', 'bearerAuth', 'type'));
        self::assertSame('bearer', self::within($description, 'components', 'securitySchemes', 'bearerAuth', 'scheme'));
        self::assertSame('JWT', self::within($description, 'components', 'securitySchemes', 'bearerAuth', 'bearerFormat'));
    }

    public function test_the_description_requires_the_bearer_scheme_of_every_operation(): void
    {
        $description = $this->description();

        self::assertEquals([['bearerAuth' => []]], $description['security'] ?? null);
        foreach (array_keys($this->describedOperations($description)) as $name) {
            [$method, $path] = explode(' ', $name, 2);
            self::assertNull(self::within($description, 'paths', $path, strtolower($method), 'security'), $name.' replaces the security of the description.');
        }
    }

    public function test_the_description_documents_a_401_with_the_challenge_header_on_every_operation(): void
    {
        $operations = $this->describedOperations($this->description());

        self::assertNotSame([], $operations);
        foreach ($operations as $name => $operation) {
            self::assertIsArray(self::within($operation, 'responses', '401'), $name.' documents no 401.');
            self::assertIsArray(self::within($operation, 'responses', '401', 'content', 'application/problem+json'), $name.' documents its 401 as no problem.');
            self::assertTrue(self::within($operation, 'responses', '401', 'headers', 'WWW-Authenticate', 'required'), $name.' does not require WWW-Authenticate.');
            self::assertNull(self::within($operation, 'responses', '403'), $name.' documents a 403, which the channel never answers.');
        }
    }

    /**
     * @return list<array{string, string}>
     */
    private function operations(): array
    {
        $operations = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $route) {
            if (\in_array($route->getPath(), self::PUBLIC_PATHS, true)) {
                continue;
            }

            $path = preg_replace('~\{[^}]+\}~', self::UUID, $route->getPath());
            \assert(\is_string($path));
            foreach ([] === $route->getMethods() ? ['GET'] : $route->getMethods() as $method) {
                $operations[] = [$method, $path];
            }
        }

        return $operations;
    }

    /**
     * @return array<string, mixed>
     */
    private function description(): array
    {
        $this->client->request('GET', '/api/doc.json');

        return $this->body();
    }

    /**
     * @param array<string, mixed> $description
     *
     * @return array<string, array<string, mixed>>
     */
    private function describedOperations(array $description): array
    {
        $paths = $description['paths'] ?? [];
        \assert(\is_array($paths));
        $operations = [];
        foreach ($paths as $path => $item) {
            \assert(\is_array($item));
            foreach ($item as $method => $operation) {
                if (\is_array($operation) && isset($operation['responses'])) {
                    $operations[strtoupper((string) $method).' '.$path] = array_combine(array_map(strval(...), array_keys($operation)), $operation);
                }
            }
        }

        return $operations;
    }

    private static function within(mixed $node, string ...$path): mixed
    {
        foreach ($path as $key) {
            if (!\is_array($node) || !\array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return $node;
    }
}
