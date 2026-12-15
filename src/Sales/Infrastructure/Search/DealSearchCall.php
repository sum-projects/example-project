<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use Closure;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastic\Elasticsearch\Exception\ServerResponseException;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Elastic\Transport\Exception\NoNodeAvailableException;
use LogicException;
use Throwable;

final readonly class DealSearchCall
{
    private const int TOO_MANY_REQUESTS = 429;
    private const int NOT_FOUND = 404;
    private const string MISSING_INDEX = 'index_not_found_exception';

    /**
     * @param Closure(): mixed $call
     *
     * @return array<mixed>
     */
    public static function run(Closure $call): array
    {
        try {
            $response = $call();
        } catch (NoNodeAvailableException $e) {
            throw new DealSearchUnavailable('Elasticsearch cannot be reached.', $e);
        } catch (ServerResponseException $e) {
            throw new DealSearchUnavailable(\sprintf('Elasticsearch answered with status %d.', $e->getCode()));
        } catch (ClientResponseException $e) {
            throw self::refusal($e);
        }

        if (!$response instanceof Elasticsearch) {
            throw new LogicException('The Elasticsearch client answered asynchronously.');
        }

        return $response->asArray();
    }

    private static function refusal(ClientResponseException $e): Throwable
    {
        $status = $e->getCode();
        $type = self::errorType($e);

        if (self::TOO_MANY_REQUESTS === $status || (self::NOT_FOUND === $status && self::MISSING_INDEX === $type)) {
            return new DealSearchUnavailable(\sprintf('Elasticsearch answered with status %d (%s).', $status, $type));
        }

        return new DealDocumentRefused($status, $type);
    }

    private static function errorType(ClientResponseException $e): string
    {
        $body = json_decode((string) $e->getResponse()->getBody(), true);
        $error = \is_array($body) ? ($body['error'] ?? null) : null;
        $type = \is_array($error) ? ($error['type'] ?? null) : null;

        return \is_string($type) ? $type : 'unknown';
    }
}
