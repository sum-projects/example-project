<?php declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client that answers every request with the same response, or fails with the same
 * exception: the edge of the system, below the real client under test.
 */
final readonly class StubHttpClient implements ClientInterface
{
    public function __construct(private ResponseInterface|\Throwable $answer)
    {
    }

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        if ($this->answer instanceof \Throwable) {
            throw $this->answer;
        }

        return $this->answer;
    }
}
