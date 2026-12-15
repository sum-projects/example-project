<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Middleware;

use App\Shared\Application\Failure\ConcurrentModification;
use App\Shared\Infrastructure\Bus\CommandTransaction;
use App\Shared\Infrastructure\Bus\NestedCommandDispatch;
use App\Shared\Infrastructure\Bus\UniqueIndexes;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

final class TransactionMiddleware implements MiddlewareInterface, ResetInterface
{
    private bool $handlingCommand = false;

    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly CommandTransaction $transaction,
        private readonly UniqueIndexes $uniqueIndexes,
    ) {
    }

    #[Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if ($this->handlingCommand) {
            throw NestedCommandDispatch::of($envelope->getMessage());
        }

        $this->handlingCommand = true;
        $level = $this->connection->getTransactionNestingLevel();

        try {
            $manager = $this->registry->getManager();
            $this->transaction->begin();

            try {
                $envelope = $stack->next()->handle($envelope, $stack);
                $this->transaction->assertActive();
                $manager->flush();
                $this->transaction->assertActive();
                $this->connection->commit();

                return $envelope;
            } catch (Throwable $e) {
                $this->rollBackTo($level);

                if ($this->lostRace($e)) {
                    throw ConcurrentModification::duringWrite($e);
                }

                $violation = $this->uniqueViolation($e);
                $failure = null === $violation ? null : $this->uniqueIndexes->failureOf($violation);

                throw $failure ?? $e;
            }
        } finally {
            $this->registry->getManager()->clear();
            $this->discardIfClosed();
            $this->transaction->end();
            $this->handlingCommand = false;
        }
    }

    #[Override]
    public function reset(): void
    {
        $this->handlingCommand = false;
    }

    private function rollBackTo(int $level): void
    {
        try {
            while ($this->connection->getTransactionNestingLevel() > $level) {
                $this->connection->rollBack();
            }
        } catch (Throwable $rollbackFailure) {
            $this->logger->error('The rollback of a command failed; the connection was closed.', ['exception' => $rollbackFailure]);
            $this->connection->close();
        }
    }

    private function lostRace(Throwable $e): bool
    {
        return $this->unwrapped($e) instanceof OptimisticLockException;
    }

    private function uniqueViolation(Throwable $e): ?UniqueConstraintViolationException
    {
        $e = $this->unwrapped($e);

        return $e instanceof UniqueConstraintViolationException ? $e : null;
    }

    private function unwrapped(Throwable $e): Throwable
    {
        return $e instanceof HandlerFailedException ? array_first($e->getWrappedExceptions()) ?? $e : $e;
    }

    private function discardIfClosed(): void
    {
        $manager = $this->registry->getManager();
        if ($manager instanceof EntityManagerInterface && !$manager->isOpen()) {
            $this->registry->resetManager();
        }
    }
}
