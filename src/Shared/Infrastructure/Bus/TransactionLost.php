<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

/**
 * The transaction a command runs in is gone: the connection was lost and closed, or a rollback
 * failed and left it in a state nobody can vouch for. Whatever the command wrote is not stored and
 * what it would write next must not be, so it stops before it writes anything more.
 */
final class TransactionLost extends \RuntimeException
{
    public static function duringQuery(\Throwable $rollbackFailure): self
    {
        return new self('A query ended and its transaction could not be rolled back; the connection was lost and closed.', 0, $rollbackFailure);
    }

    public static function beforeWrite(): self
    {
        return new self('The transaction of the command is gone (the connection was lost or closed and may have reconnected). Nothing was written by this step.');
    }
}
