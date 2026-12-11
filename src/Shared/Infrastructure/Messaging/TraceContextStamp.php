<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\Messenger\Stamp\StampInterface;

final readonly class TraceContextStamp implements StampInterface
{
    public function __construct(
        public string $traceparent,
        public ?string $tracestate = null,
    ) {
    }
}
