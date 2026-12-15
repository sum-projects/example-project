<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Middleware;

use App\Shared\Infrastructure\Bus\TransactionLost;
use Doctrine\DBAL\Connection;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Throwable;

final readonly class ReadOnlyTransactionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $level = $this->connection->getTransactionNestingLevel();

        try {
            $this->connection->beginTransaction();
        } catch (Throwable $failure) {
            $this->connection->close();

            throw $failure;
        }

        try {
            $this->connection->executeStatement(0 === $level ? 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY' : 'SET TRANSACTION READ ONLY');
            $handled = $stack->next()->handle($envelope, $stack);
        } catch (Throwable $failure) {
            $this->unwind($level, mustSucceed: false);

            throw $failure;
        }

        $this->unwind($level, mustSucceed: $level > 0);

        return $handled;
    }

    /**
     * @throws TransactionLost
     */
    private function unwind(int $level, bool $mustSucceed): void
    {
        try {
            while ($this->connection->getTransactionNestingLevel() > $level) {
                $this->connection->rollBack();
            }
        } catch (Throwable $rollbackFailure) {
            $this->logger->error('The rollback of a query failed; the connection was closed.', ['exception' => $rollbackFailure]);
            $this->connection->close();

            if ($mustSucceed) {
                throw TransactionLost::duringQuery($rollbackFailure);
            }
        }
    }
}
