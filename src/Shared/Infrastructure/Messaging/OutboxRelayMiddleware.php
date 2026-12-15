<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use App\Shared\Infrastructure\Telemetry\Bus\PublishTracer;
use Override;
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

final readonly class OutboxRelayMiddleware implements MiddlewareInterface
{
    private const string APP_ID = 'crm';

    public function __construct(
        #[Autowire(service: 'messenger.transport.events')]
        private SenderInterface $events,
        private IntegrationEventTypes $types,
        private PublishTracer $tracer,
    ) {
    }

    #[Override]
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

        $outgoing = self::withoutTheRetryStateOfTheOutbox($envelope)
            ->with(new AmqpStamp($name, \AMQP_NOPARAM, $attributes));

        try {
            $this->tracer->publishing($outgoing, $name, function (Envelope $traced): void {
                $this->events->send($traced);
            });
        } catch (TransportException $e) {
            throw new RecoverableMessageHandlingException(\sprintf('The broker did not take "%s": %s', $name, $e->getMessage()), 0, $e);
        }

        return $envelope;
    }

    private static function withoutTheRetryStateOfTheOutbox(Envelope $envelope): Envelope
    {
        return $envelope
            ->withoutAll(RedeliveryStamp::class)
            ->withoutAll(DelayStamp::class);
    }
}
