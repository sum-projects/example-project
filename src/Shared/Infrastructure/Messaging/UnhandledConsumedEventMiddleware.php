<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * A message that a worker received from a module's queue and that no handler took is a fault, not
 * a message nobody wants: the queue is bound to the event, so a handler is missing or hears another
 * queue. Without this, the bus acknowledges it and the event is gone. It fails at once, without
 * retries that could not help, and so ends in the failure transport.
 *
 * A domain event, or an event that is published in this process, was not received from anywhere and
 * may have no handler. The outbox is no consumer: the relay takes its messages before this runs.
 */
final readonly class UnhandledConsumedEventMiddleware implements MiddlewareInterface
{
    #[\Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $handled = $stack->next()->handle($envelope, $stack);

        $received = $envelope->last(ReceivedStamp::class)?->getTransportName();
        if (null === $received || Transports::OUTBOX === $received || [] !== $handled->all(HandledStamp::class)) {
            return $handled;
        }

        throw new UnrecoverableMessageHandlingException(\sprintf('No handler of %s listens to the transport "%s". Its handler has to be in the module that owns that transport.', $envelope->getMessage()::class, $received));
    }
}
