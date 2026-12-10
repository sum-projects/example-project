<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Support\MessagingTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A message that has to go to the failure transport and cannot get there is not acknowledged:
 * it stays on its queue, and the next worker takes it.
 */
final class NothingLostWhenStoringTheFailureFailsTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function messagesThatEndInTheFailureTransport(): iterable
    {
        yield 'a message nobody can decode' => ['{"id":"lost-marker"}', 'tests.note_written.v1'];
        yield 'a message the consumer refuses for good' => [
            json_encode(['id' => 'x', 'text' => NoteWrittenIntegrationEvent::REJECT_IN_CONSUMER], \JSON_THROW_ON_ERROR),
            'tests.note_written.v1',
        ];
    }

    #[DataProvider('messagesThatEndInTheFailureTransport')]
    public function test_the_message_is_still_on_the_queue_after_the_worker_died_and_the_next_worker_stores_it(string $body, string $type): void
    {
        $this->broker()->publish('tests.note_written.v1', $body, ['type' => $type]);
        $this->theFailureTransportBreaks();

        $death = null;
        try {
            $this->consume('tests', 1, 20);
        } catch (\Throwable $failure) {
            // Expected: the worker dies with the message in hand.
            $death = $failure;
        }
        self::assertNotNull($death, 'The worker should have died: the failure could not be stored.');
        unset($death);
        $this->theWorkerIsGone();
        $this->theFailureTransportIsBack();

        self::assertTrue($this->theMessageIsBackOnTheQueue(), 'The message was lost.');

        $this->rebootKernel();
        $this->consume('tests', 1, 20);

        self::assertCount(1, $this->failedRows());
        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    private function theFailureTransportBreaks(): void
    {
        $this->connection()->executeStatement('ALTER TABLE shared.failed_message RENAME TO failed_message_away');
    }

    private function theFailureTransportIsBack(): void
    {
        $this->connection()->executeStatement('ALTER TABLE shared.failed_message_away RENAME TO failed_message');
    }

    /**
     * What a dead process does to its connection to the broker.
     */
    private function theWorkerIsGone(): void
    {
        self::ensureKernelShutdown();
        gc_collect_cycles();
        self::bootKernel();
    }

    private function theMessageIsBackOnTheQueue(): bool
    {
        $deadline = microtime(true) + 5;
        do {
            if (!$this->broker()->isEmpty(self::QUEUE)) {
                return true;
            }
            usleep(50_000);
        } while (microtime(true) < $deadline);

        return false;
    }
}
