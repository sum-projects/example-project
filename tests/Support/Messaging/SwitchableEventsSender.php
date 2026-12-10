<?php declare(strict_types=1);

namespace App\Tests\Support\Messaging;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

/**
 * The sender of the relay towards the broker, with a switch: when it is on, sending fails with an
 * error that says nothing about the broker.
 */
final readonly class SwitchableEventsSender implements SenderInterface
{
    public function __construct(
        private SenderInterface $events,
        private bool $failing,
    ) {
    }

    #[\Override]
    public function send(Envelope $envelope): Envelope
    {
        if ($this->failing) {
            throw new \RuntimeException('The relay failed for a reason of its own.');
        }

        return $this->events->send($envelope);
    }
}
