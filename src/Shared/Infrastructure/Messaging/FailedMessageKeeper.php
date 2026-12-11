<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

final readonly class FailedMessageKeeper
{
    private const int AFTER_THE_RETRY_AND_FAILURE_TRANSPORT_LISTENERS = -200;

    public function __construct(
        #[Autowire(service: 'messenger.transport.failed')]
        private SenderInterface $failed,
    ) {
    }

    #[AsEventListener(event: WorkerMessageFailedEvent::class, priority: self::AFTER_THE_RETRY_AND_FAILURE_TRANSPORT_LISTENERS)]
    public function keep(WorkerMessageFailedEvent $event): void
    {
        if (Transports::FAILED !== $event->getReceiverName() || $event->willRetry()) {
            return;
        }

        $this->failed->send($event->getEnvelope()->with(new DelayStamp(0)));
    }
}
