<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Telemetry\Bus;

use App\Shared\Infrastructure\Messaging\IntegrationEventTypes;
use App\Shared\Infrastructure\Messaging\MessageIdStamp;
use App\Shared\Infrastructure\Messaging\Transports;
use App\Shared\Infrastructure\Telemetry\SpanFailure;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\Context\ContextInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * The first middleware of each bus. One class serves the three buses; the container builds one
 * service per bus, told which one it sits on.
 *
 * On the event bus the span depends on where the message is on its way: `store` when an
 * integration event is published, `relay` when the relay takes it from the outbox, `process` when
 * a consumer takes it from a module's queue and `event` for a domain event.
 */
final readonly class TracingMiddleware implements MiddlewareInterface
{
    public const string COMMAND = 'command';
    public const string QUERY = 'query';
    public const string EVENT = 'event';

    public function __construct(
        private TracerInterface $tracer,
        private TraceContextCarrier $carrier,
        private IntegrationEventTypes $types,
        private string $bus,
    ) {
    }

    #[\Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $received = $envelope->last(ReceivedStamp::class)?->getTransportName();
        $class = $envelope->getMessage()::class;
        $integrationEvent = self::EVENT === $this->bus && $this->types->knows($class);
        $label = $integrationEvent ? $this->types->nameOf($class) : self::shortName($class);

        [$verb, $kind] = match (true) {
            !$integrationEvent => [$this->bus, SpanKind::KIND_INTERNAL],
            Transports::OUTBOX === $received => ['relay', SpanKind::KIND_CONSUMER],
            null !== $received => ['process', SpanKind::KIND_CONSUMER],
            default => ['store', SpanKind::KIND_PRODUCER],
        };

        $builder = $this->tracer->spanBuilder($verb.' '.$label)->setSpanKind($kind);
        if (null !== $received && ($parent = $this->carrier->extract($envelope)) instanceof ContextInterface) {
            $builder->setParent($parent);
        }

        if ($integrationEvent) {
            $builder->setAttribute('messaging.system', 'rabbitmq');
            $builder->setAttribute('messaging.destination.name', $label);
            if (($id = $envelope->last(MessageIdStamp::class)) instanceof MessageIdStamp) {
                $builder->setAttribute('messaging.message.id', $id->id);
            }
        }

        $span = $builder->startSpan();
        $scope = $span->activate();

        try {
            // The stored copy carries the context of the span that stored it.
            if ('store' === $verb) {
                $envelope = $this->carrier->stamp($envelope);
            }

            return $stack->next()->handle($envelope, $stack);
        } catch (\Throwable $exception) {
            SpanFailure::record($span, $exception);

            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /**
     * @return non-empty-string
     */
    private static function shortName(string $class): string
    {
        $position = strrpos($class, '\\');
        $name = false === $position ? $class : substr($class, $position + 1);

        return '' === $name ? 'message' : $name;
    }
}
