<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use App\Shared\Infrastructure\Telemetry\Bus\PublishTracer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpStamp;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

/**
 * The relay. A message that the worker took from the outbox is published to the exchange and goes
 * no further: no handler runs for it here. Every other message passes through.
 *
 * Because it looks at the transport the message was received from, a message retried from the
 * failure transport, which is re-stamped with the transport it came from, takes the same path.
 */
final readonly class OutboxRelayMiddleware implements MiddlewareInterface
{
    // The `type` of the AMQP properties, `message_id` and `app_id` of the wire format.
    private const string APP_ID = 'crm';

    public function __construct(
        #[Autowire(service: 'messenger.transport.events')]
        private SenderInterface $events,
        private IntegrationEventTypes $types,
        private PublishTracer $tracer,
    ) {
    }

    #[\Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if (Transports::OUTBOX !== $envelope->last(ReceivedStamp::class)?->getTransportName()) {
            return $stack->next()->handle($envelope, $stack);
        }

        $name = $this->types->nameOf($envelope->getMessage()::class);
        $attributes = ['type' => $name, 'app_id' => self::APP_ID];
        if (($id = $envelope->last(MessageIdStamp::class)) instanceof MessageIdStamp) {
            $attributes['message_id'] = $id->id;
        }

        // How often the relay tried says nothing about how often a consumer failed, and the
        // consumer's retries are counted from the redelivery stamp. The delay was meant for the
        // outbox row, not for the broker.
        $outgoing = $envelope
            ->withoutAll(RedeliveryStamp::class)
            ->withoutAll(DelayStamp::class)
            ->with(new AmqpStamp($name, \AMQP_NOPARAM, $attributes));

        try {
            $this->tracer->publishing($outgoing, $name, function (Envelope $traced): void {
                $this->events->send($traced);
            });
        } catch (TransportException $e) {
            // The broker being away is no reason to give up: the event stays in the outbox and
            // is tried again for as long as it takes, with the pause of the outbox's retry strategy.
            throw new RecoverableMessageHandlingException(\sprintf('The broker did not take "%s": %s', $name, $e->getMessage()), 0, $e);
        }

        return $envelope;
    }
}
