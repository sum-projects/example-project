<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

/**
 * The wire format of integration events (ADR 0013): a JSON object under a stable name, with plain
 * headers. Nothing it writes names a PHP class, and it reads only what the registry names.
 */
final readonly class IntegrationEventSerializer implements SerializerInterface
{
    private const string TYPE = 'type';
    private const string ID = 'id';
    private const string TRACEPARENT = 'traceparent';
    private const string TRACESTATE = 'tracestate';
    private const string RETRY_COUNT = 'retry-count';

    public function __construct(
        private IntegrationEventTypes $types,
        private IntegrationEventShape $shape = new IntegrationEventShape(),
    ) {
    }

    #[\Override]
    public function encode(Envelope $envelope): array
    {
        $message = $envelope->getMessage();

        // An undecodable message that is sent on again, for a retry, goes back as it came: its own
        // bytes and headers, so that nothing about it changes on the way.
        if ($message instanceof MessageDecodingFailedException) {
            /** @var array{body: string, headers?: array<string, string>} $original what the transport handed over */
            $original = $message->encodedEnvelope;

            return $original;
        }

        $name = $this->types->knows($message::class)
            ? $this->types->nameOf($message::class)
            : throw new InvalidArgumentException(\sprintf('%s is not a registered integration event and cannot be put on the wire.', $message::class));

        $properties = [];
        foreach (get_object_vars($message) as $property => $value) {
            if (null !== $value && !\is_scalar($value)) {
                throw new InvalidArgumentException(\sprintf('Property "%s" of %s is a %s; an integration event carries scalars and null only.', $property, $message::class, get_debug_type($value)));
            }

            // JSON has no infinity and no NaN: such an event cannot be written, and one written by
            // another client as 1e999 cannot be read back into something that can be written again.
            if (\is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException(\sprintf('Property "%s" of %s is not a finite number, which JSON cannot carry.', $property, $message::class));
            }

            $properties[$property] = $value;
        }

        // The sender moves Content-Type out of the headers and into the AMQP property of that name.
        $headers = [self::TYPE => $name, 'Content-Type' => 'application/json'];

        if (($id = $envelope->last(MessageIdStamp::class)) instanceof MessageIdStamp) {
            $headers[self::ID] = $id->id;
        }

        if (($context = $envelope->last(TraceContextStamp::class)) instanceof TraceContextStamp) {
            $headers[self::TRACEPARENT] = $context->traceparent;
            if (null !== $context->tracestate) {
                $headers[self::TRACESTATE] = $context->tracestate;
            }
        }

        if (($retries = RedeliveryStamp::getRetryCountFromEnvelope($envelope)) > 0) {
            $headers[self::RETRY_COUNT] = (string) $retries;
        }

        return [
            // An object even when empty, so that the body is always a JSON object.
            'body' => json_encode((object) $properties, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION),
            'headers' => $headers,
        ];
    }

    /**
     * @param array<string, mixed> $encodedEnvelope what a transport hands over; a foreign client may
     *                                              have written anything into it
     */
    #[\Override]
    public function decode(array $encodedEnvelope): Envelope
    {
        try {
            return $this->read($encodedEnvelope);
        } catch (MessageDecodingFailedException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Whatever goes wrong, the message is undecodable and the transport has to treat it so.
            throw new MessageDecodingFailedException($e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $encodedEnvelope
     */
    private function read(array $encodedEnvelope): Envelope
    {
        $headers = $encodedEnvelope['headers'] ?? [];
        if (!\is_array($headers)) {
            throw new MessageDecodingFailedException('The headers are not a map.');
        }

        $name = $this->stringHeader($headers, self::TYPE);
        if (null === $name || !$this->types->hasName($name)) {
            throw new MessageDecodingFailedException(\sprintf('Unknown integration event type "%s".', $name ?? ''));
        }

        $body = $encodedEnvelope['body'] ?? null;
        if (!\is_string($body)) {
            throw new MessageDecodingFailedException(\sprintf('The body of "%s" is not a string.', $name));
        }

        $message = $this->denormalize($this->types->classOf($name), $name, $body);

        $stamps = [];
        if (null !== ($id = $this->stringHeader($headers, self::ID)) && '' !== $id) {
            $stamps[] = new MessageIdStamp($id);
        }

        if (null !== ($traceparent = $this->stringHeader($headers, self::TRACEPARENT)) && '' !== $traceparent) {
            $tracestate = $this->stringHeader($headers, self::TRACESTATE);
            $stamps[] = new TraceContextStamp($traceparent, '' === $tracestate ? null : $tracestate);
        }

        $retries = $headers[self::RETRY_COUNT] ?? null;
        if (null !== $retries && (!(\is_string($retries) || \is_int($retries)) || !ctype_digit((string) $retries))) {
            throw new MessageDecodingFailedException(\sprintf('The header "%s" of "%s" is not a count.', self::RETRY_COUNT, $name));
        }

        if (null !== $retries && (int) $retries > 0) {
            $stamps[] = new RedeliveryStamp((int) $retries);
        }

        return new Envelope($message, $stamps);
    }

    /**
     * @param array<array-key, mixed> $headers
     */
    private function stringHeader(array $headers, string $header): ?string
    {
        $value = $headers[$header] ?? null;
        if (null !== $value && !\is_string($value)) {
            throw new MessageDecodingFailedException(\sprintf('The header "%s" is a %s, not a string.', $header, get_debug_type($value)));
        }

        return $value;
    }

    /**
     * @param class-string $class
     */
    private function denormalize(string $class, string $name, string $body): object
    {
        try {
            $data = json_decode($body, false, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new MessageDecodingFailedException(\sprintf('The body of "%s" is not valid JSON: %s', $name, $e->getMessage()), 0, $e);
        }

        if (!$data instanceof \stdClass) {
            throw new MessageDecodingFailedException(\sprintf('The body of "%s" is not a JSON object.', $name));
        }

        $properties = get_object_vars($data);
        $arguments = [];
        foreach ($this->shape->parametersOf($class) as $parameter) {
            if (!\array_key_exists($parameter->getName(), $properties)) {
                throw new MessageDecodingFailedException(\sprintf('"%s" has no property "%s".', $name, $parameter->getName()));
            }

            $arguments[$parameter->getName()] = $this->coerce($parameter, $name, $properties[$parameter->getName()]);
        }

        // Properties the class does not know stay unread: a compatible addition needs no new version.
        return new $class(...$arguments);
    }

    private function coerce(\ReflectionParameter $parameter, string $name, mixed $value): int|float|string|bool|null
    {
        $type = $parameter->getType();
        \assert($type instanceof \ReflectionNamedType);

        if (null === $value) {
            return $type->allowsNull() ? null : throw $this->illTyped($parameter, $name, $type, $value);
        }

        return match ($type->getName()) {
            'string' => \is_string($value) ? $value : throw $this->illTyped($parameter, $name, $type, $value),
            'int' => \is_int($value) ? $value : throw $this->illTyped($parameter, $name, $type, $value),
            // JSON writes 1.0 as 1.0 and a client may write 1, so an integer is a valid float.
            'float' => match (true) {
                \is_float($value) && !is_finite($value) => throw new MessageDecodingFailedException(\sprintf('Property "%s" of "%s" is not a finite number.', $parameter->getName(), $name)),
                \is_int($value) || \is_float($value) => (float) $value,
                default => throw $this->illTyped($parameter, $name, $type, $value),
            },
            default => \is_bool($value) ? $value : throw $this->illTyped($parameter, $name, $type, $value),
        };
    }

    private function illTyped(\ReflectionParameter $parameter, string $name, \ReflectionNamedType $type, mixed $value): MessageDecodingFailedException
    {
        return new MessageDecodingFailedException(\sprintf('Property "%s" of "%s" must be %s, %s given.', $parameter->getName(), $name, $type->getName(), get_debug_type($value)));
    }
}
