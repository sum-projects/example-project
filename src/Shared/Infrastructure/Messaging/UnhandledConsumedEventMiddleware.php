<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Override;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

final readonly class UnhandledConsumedEventMiddleware implements MiddlewareInterface
{
    #[Override]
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
