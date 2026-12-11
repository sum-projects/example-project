<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Middleware;

use App\Shared\Infrastructure\Bus\TransactionLost;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * A query runs in a transaction that PostgreSQL treats as read-only, so a query that writes
 * fails in the database (Q1). The transaction is never committed. Inside a command it is a
 * savepoint: the query sees the command's uncommitted writes, and the command can write again
 * once the savepoint is rolled back, because the read-only mode ends with it.
 */
final readonly class ReadOnlyTransactionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    #[\Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $level = $this->connection->getTransactionNestingLevel();

        try {
            $this->connection->beginTransaction();
        } catch (\Throwable $failure) {
            // DBAL counts the transaction before it asks for it. Closing the connection forgets the
            // count; a command around the query notices that its transaction is gone.
            $this->connection->close();

            throw $failure;
        }

        try {
            // On its own a query reads one snapshot, so that its statements agree with each other (a
            // count and a page). Inside a command it is a savepoint, whose isolation cannot change.
            $this->connection->executeStatement(0 === $level ? 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY' : 'SET TRANSACTION READ ONLY');
            $handled = $stack->next()->handle($envelope, $stack);
        } catch (\Throwable $failure) {
            // The failure of the query is the one to report; a rollback that fails on top of it is
            // logged and does not replace it.
            $this->unwind($level, mustSucceed: false);

            throw $failure;
        }

        // The query succeeded. Inside a command a lost rollback is not a detail: the connection is
        // gone with the command's transaction, and the command must not go on as if it were not.
        $this->unwind($level, mustSucceed: $level > 0);

        return $handled;
    }

    /**
     * @throws TransactionLost when the rollback fails and the caller needs to know
     */
    private function unwind(int $level, bool $mustSucceed): void
    {
        try {
            while ($this->connection->getTransactionNestingLevel() > $level) {
                $this->connection->rollBack();
            }
        } catch (\Throwable $rollbackFailure) {
            $this->logger->error('The rollback of a query failed; the connection was closed.', ['exception' => $rollbackFailure]);
            // Closed, so that what is left of the transaction state is certain: nothing is open.
            $this->connection->close();

            if ($mustSucceed) {
                throw TransactionLost::duringQuery($rollbackFailure);
            }
        }
    }
}
