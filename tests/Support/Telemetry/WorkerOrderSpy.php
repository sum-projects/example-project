<?php declare(strict_types=1);

namespace App\Tests\Support\Telemetry;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;

/**
 * Notes the moment the worker announces that a message is handled or failed. The worker
 * acknowledges the message after that announcement, so whatever is noted later happened after it.
 */
final readonly class WorkerOrderSpy
{
    public function __construct(private RecordedSpans $spans)
    {
    }

    #[AsEventListener(event: WorkerMessageHandledEvent::class, priority: -100000)]
    public function handled(): void
    {
        $this->spans->order[] = 'handled';
    }

    #[AsEventListener(event: WorkerMessageFailedEvent::class, priority: -100000)]
    public function failed(): void
    {
        $this->spans->order[] = 'failed';
    }
}
