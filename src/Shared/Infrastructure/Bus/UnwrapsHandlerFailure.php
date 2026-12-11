<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\StampInterface;

trait UnwrapsHandlerFailure
{
    /**
     * @param list<StampInterface> $stamps
     */
    private function dispatchOn(MessageBusInterface $bus, object $message, array $stamps = []): Envelope
    {
        try {
            return $bus->dispatch($message, $stamps);
        } catch (HandlerFailedException $e) {
            throw array_first($e->getWrappedExceptions()) ?? $e;
        }
    }
}
