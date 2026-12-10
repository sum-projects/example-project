<?php declare(strict_types=1);

namespace App\Tests\Support;

/**
 * A message as the broker delivered it.
 */
final readonly class ReceivedMessage
{
    public string $body;
    public string $routingKey;

    /** @var array<string, mixed> */
    public array $headers;
    public string $contentType;
    public int $deliveryMode;
    public string $messageId;
    public string $type;
    public string $appId;

    public function __construct(\AMQPEnvelope $envelope)
    {
        $this->body = $envelope->getBody();
        $this->routingKey = $envelope->getRoutingKey();
        $headers = [];
        foreach ($envelope->getHeaders() as $name => $value) {
            $headers[(string) $name] = $value;
        }
        $this->headers = $headers;
        $this->contentType = (string) $envelope->getContentType();
        $this->deliveryMode = $envelope->getDeliveryMode();
        $this->messageId = (string) $envelope->getMessageId();
        $this->type = (string) $envelope->getType();
        $this->appId = (string) $envelope->getAppId();
    }
}
