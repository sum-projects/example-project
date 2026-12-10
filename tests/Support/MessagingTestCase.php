<?php declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use Symfony\Component\Messenger\Envelope;

/**
 * A test of the asynchronous leg: it commits to the database of the test environment and talks
 * to the broker of the virtual host app_test, so it starts from a clean state and puts everything
 * back. No test of this kind touches the virtual host app or the development database.
 */
abstract class MessagingTestCase extends SharedKernelTestCase
{
    use OverridesEnvironment;

    protected const string QUEUE = 'crm.tests';

    private string $brokerUrl = '';

    private bool $started = false;

    /**
     * Boots the kernel, clears what an earlier run may have left, creates the fixture tables and
     * declares the topology.
     */
    protected function startMessagingTest(): void
    {
        $url = $_SERVER['RABBITMQ_URL'] ?? null;
        self::assertIsString($url);
        $this->brokerUrl = $url;

        self::bootKernel();
        $this->started = true;
        $this->clearDatabase();
        FixtureSchema::create($this->connection());

        $this->console('shared:messaging:setup');
        $this->emptyTheBroker();
    }

    /**
     * What a retry holds back in a delay queue goes first, so that nothing returns to the queue
     * after it was emptied.
     */
    protected function emptyTheBroker(): void
    {
        $broker = $this->broker();
        $broker->removeDelayedMessages();
        $broker->purge(self::QUEUE);
    }

    protected function broker(): Broker
    {
        return new Broker($this->brokerUrl);
    }

    /**
     * The kernel as it is booted again after the environment changed.
     */
    protected function rebootKernel(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function outboxRows(): array
    {
        return $this->connection()->fetchAllAssociative('SELECT * FROM shared.outbox ORDER BY id');
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function failedRows(): array
    {
        return $this->connection()->fetchAllAssociative('SELECT * FROM shared.failed_message ORDER BY id');
    }

    /**
     * The envelope that a row of the failed transport holds.
     *
     * @param array<string, mixed> $row
     */
    protected function envelopeOf(array $row): Envelope
    {
        // The failed transport keeps Messenger's own serialization, with the special characters escaped.
        $envelope = unserialize(stripcslashes(Sql::text($row, 'body')));
        self::assertInstanceOf(Envelope::class, $envelope);

        return $envelope;
    }

    #[After]
    protected function cleanUpMessagingTest(): void
    {
        if (!$this->started) {
            return;
        }

        $this->restoreEnvironment();
        // The kernel may have been booted against another broker: a clean one for the cleaning.
        self::ensureKernelShutdown();
        self::bootKernel();

        $this->clearDatabase();
        FixtureSchema::drop($this->connection());
        $this->emptyTheBroker();
        $this->started = false;
    }

    private function clearDatabase(): void
    {
        // A test that broke the failed transport on purpose may not have put its table back.
        if (null === $this->connection()->fetchOne("SELECT to_regclass('shared.failed_message')")) {
            $this->connection()->executeStatement('ALTER TABLE shared.failed_message_away RENAME TO failed_message');
        }

        $this->connection()->executeStatement('DELETE FROM shared.outbox');
        $this->connection()->executeStatement('DELETE FROM shared.failed_message');
        FixtureSchema::drop($this->connection());
    }
}
