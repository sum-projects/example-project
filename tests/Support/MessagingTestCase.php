<?php declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use Symfony\Component\Messenger\Envelope;

abstract class MessagingTestCase extends SharedKernelTestCase
{
    use OverridesEnvironment;

    protected const string QUEUE = 'crm.tests';

    private string $brokerUrl = '';

    private bool $started = false;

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
     * @param array<string, mixed> $row
     */
    protected function envelopeOf(array $row): Envelope
    {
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
        self::ensureKernelShutdown();
        self::bootKernel();

        $this->clearDatabase();
        FixtureSchema::drop($this->connection());
        $this->emptyTheBroker();
        $this->started = false;
    }

    private function clearDatabase(): void
    {
        if (null === $this->connection()->fetchOne("SELECT to_regclass('shared.failed_message')")) {
            $this->connection()->executeStatement('ALTER TABLE shared.failed_message_away RENAME TO failed_message');
        }

        $this->connection()->executeStatement('DELETE FROM shared.outbox');
        $this->connection()->executeStatement('DELETE FROM shared.failed_message');
        FixtureSchema::drop($this->connection());
    }
}
