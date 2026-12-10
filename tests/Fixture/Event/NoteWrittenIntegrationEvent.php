<?php declare(strict_types=1);

namespace App\Tests\Fixture\Event;

final readonly class NoteWrittenIntegrationEvent
{
    /** A text that makes the fixture consumer fail. */
    public const string FAIL_IN_CONSUMER = 'fail-in-consumer';

    /** A text that makes the fixture consumer refuse the message for good, without retries. */
    public const string REJECT_IN_CONSUMER = 'reject-in-consumer';

    public function __construct(
        public string $id,
        public string $text,
    ) {
    }
}
