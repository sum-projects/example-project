<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The identity of the transaction that the command being handled runs in. A transaction that was
 * lost is not told from one that is merely open by asking whether a transaction is active: a
 * connection that is closed reconnects at the next statement, and Doctrine's unit of work then
 * opens a transaction of its own around the flush and commits it, outside the command.
 *
 * So the transaction is known by the nesting level it was opened at and by the native connection it
 * was opened on, and both have to be as they were before anything is written. What this cannot see:
 * a handler that commits and begins again on the same connection.
 */
final class CommandTransaction implements ResetInterface
{
    private mixed $native = null;
    private int $level = 0;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function begin(): void
    {
        try {
            $this->connection->beginTransaction();
        } catch (\Throwable $failure) {
            // DBAL counts the transaction before it asks for it. Closing the connection forgets the
            // count, so that the next command begins a transaction and not a savepoint in none.
            $this->connection->close();

            throw $failure;
        }

        $this->level = $this->connection->getTransactionNestingLevel();
        $this->native = $this->connection->getNativeConnection();
    }

    /**
     * @throws TransactionLost when the transaction the command began is no longer the one running
     */
    public function assertActive(): void
    {
        // The level first: a closed connection reports 0 and has not reconnected yet, and asking
        // for its native connection would reconnect it.
        if (null === $this->native
            || $this->connection->getTransactionNestingLevel() !== $this->level
            || $this->connection->getNativeConnection() !== $this->native
        ) {
            throw TransactionLost::beforeWrite();
        }
    }

    public function end(): void
    {
        $this->native = null;
        $this->level = 0;
    }

    #[\Override]
    public function reset(): void
    {
        $this->end();
    }
}
