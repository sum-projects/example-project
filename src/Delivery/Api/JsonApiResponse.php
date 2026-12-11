<?php declare(strict_types=1);

namespace App\Delivery\Api;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * A JSON answer of the channel, written as the problem details are: slashes and unicode as they are.
 */
final class JsonApiResponse extends JsonResponse
{
    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    public function __construct(array $data, int $status = self::HTTP_OK, array $headers = [])
    {
        parent::__construct(null, $status, $headers);

        $this->encodingOptions = \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR;
        $this->setData($data);
    }
}
