<?php declare(strict_types=1);

namespace App\Tests\Support\Elasticsearch;

use LogicException;
use Nyholm\Psr7\Response;
use Override;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class ScriptedHttpClient implements ClientInterface
{
    public int $requestsSent = 0;

    /**
     * @param list<ResponseInterface|'refused'> $script
     */
    public function __construct(private array $script)
    {
    }

    public static function answering(int $status, string $errorType = 'stub_exception'): ResponseInterface
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json', 'X-Elastic-Product' => 'Elasticsearch'],
            json_encode(['error' => ['type' => $errorType], 'status' => $status], \JSON_THROW_ON_ERROR),
        );
    }

    public static function healthy(): ResponseInterface
    {
        return new Response(
            200,
            ['Content-Type' => 'application/json', 'X-Elastic-Product' => 'Elasticsearch'],
            json_encode(['cluster_name' => 'stub'], \JSON_THROW_ON_ERROR),
        );
    }

    #[Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        ++$this->requestsSent;
        $answer = array_shift($this->script) ?? throw new LogicException('The script of the stub is exhausted.');

        return 'refused' === $answer ? throw new ConnectionRefused($request) : $answer;
    }
}
