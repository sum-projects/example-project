<?php declare(strict_types=1);

namespace App\Shared\UserInterface\Http\Response;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\SerializerInterface;

final readonly class JsonReplyRenderer
{
    private const int ENCODING_OPTIONS = \JSON_UNESCAPED_SLASHES
        | \JSON_UNESCAPED_UNICODE
        | \JSON_INVALID_UTF8_SUBSTITUTE
        | \JSON_PRESERVE_ZERO_FRACTION
        | \JSON_THROW_ON_ERROR;

    public function __construct(private SerializerInterface $serializer)
    {
    }

    public function render(JsonReply $reply): Response
    {
        $content = null === $reply->body
            ? null
            : $this->serializer->serialize($reply->body, JsonEncoder::FORMAT, [JsonEncode::OPTIONS => self::ENCODING_OPTIONS]);

        return new Response($content, $reply->status, $reply->headers);
    }
}
