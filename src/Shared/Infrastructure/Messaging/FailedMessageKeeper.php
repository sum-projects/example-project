<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

/**
 * A message that fails again while it is retried from the failure transport stays there.
 *
 * Messenger deletes the row it took from `failed` once the retry has failed for good, and sends it
 * nowhere, because the transport it failed on is the failure transport itself. That is how a
 * message that still cannot be decoded after a fix, or whose handler still throws after the retry
 * budget of `failed` is spent, would disappear without a trace. Here it gets a new row, with the
 * newest error, before the old one is removed.
 */
final readonly class FailedMessageKeeper
{
    public function __construct(
        #[Autowire(service: 'messenger.transport.failed')]
        private SenderInterface $failed,
    ) {
    }

    // After the listeners that retry (100) and that send to the failure transport (-100).
    #[AsEventListener(event: WorkerMessageFailedEvent::class, priority: -200)]
    public function keep(WorkerMessageFailedEvent $event): void
    {
        if (Transports::FAILED !== $event->getReceiverName() || $event->willRetry()) {
            return;
        }

        $this->failed->send($event->getEnvelope()->with(new DelayStamp(0)));
    }
}
