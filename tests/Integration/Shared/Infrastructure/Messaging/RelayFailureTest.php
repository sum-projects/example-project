<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Support\MessagingTestCase;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;

/**
 * A broker that cannot be reached is waited for. Any other error of the relay is retried a few
 * times and then the message goes to the failure transport.
 */
final class RelayFailureTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_an_error_of_the_relay_that_is_no_broker_failure_is_retried_three_times_and_then_lands_in_the_failed_transport(): void
    {
        $this->aNoteIsWaitingInTheOutboxAndTheRelayFails();

        // The first attempt and three retries.
        $this->consume('outbox', 4, 30);

        self::assertCount(1, $this->failedRows());
        self::assertSame([], $this->outboxRows());
        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    public function test_the_failed_row_of_the_relay_remembers_that_it_came_from_the_outbox(): void
    {
        $this->aNoteIsWaitingInTheOutboxAndTheRelayFails();
        $this->consume('outbox', 4, 30);

        $stamp = $this->envelopeOf($this->failedRows()[0])->last(SentToFailureTransportStamp::class);

        self::assertInstanceOf(SentToFailureTransportStamp::class, $stamp);
        self::assertSame('outbox', $stamp->getOriginalReceiverName());
    }

    public function test_a_row_that_fails_once_is_retried_before_it_is_given_up(): void
    {
        $this->aNoteIsWaitingInTheOutboxAndTheRelayFails();

        $this->consume('outbox', 1, 30);

        self::assertSame([], $this->failedRows());
        self::assertCount(1, $this->outboxRows());
    }

    private function aNoteIsWaitingInTheOutboxAndTheRelayFails(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));
        $this->overrideEnvironment('TESTS_RELAY_FAILS', '1');
        $this->rebootKernel();
    }
}
