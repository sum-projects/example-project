<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use Doctrine\DBAL\Connection;
use Override;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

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
        } catch (Throwable $failure) {
            $this->connection->close();

            throw $failure;
        }

        $this->level = $this->connection->getTransactionNestingLevel();
        $this->native = $this->connection->getNativeConnection();
    }

    /**
     * @throws TransactionLost
     */
    public function assertActive(): void
    {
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

    #[Override]
    public function reset(): void
    {
        $this->end();
    }
}
