<?php declare(strict_types=1);

namespace App\Tests\Fixture\Event;

final readonly class NoteWrittenIntegrationEvent
{
    public const string FAIL_IN_CONSUMER = 'fail-in-consumer';

    public const string REJECT_IN_CONSUMER = 'reject-in-consumer';

    public function __construct(
        public string $id,
        public string $text,
    ) {
    }
}
