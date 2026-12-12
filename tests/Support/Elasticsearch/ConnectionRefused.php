<?php declare(strict_types=1);

namespace App\Tests\Support\Elasticsearch;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;

final class ConnectionRefused extends \RuntimeException implements NetworkExceptionInterface
{
    public function __construct(private readonly RequestInterface $request)
    {
        parent::__construct('Connection refused.');
    }

    #[\Override]
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
