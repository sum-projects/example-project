<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

/**
 * A command was dispatched while another one was being handled. One command is one transaction
 * and one aggregate; a follow-up on another aggregate travels as an event (Q3).
 */
final class NestedCommandDispatch extends \LogicException
{
    public static function of(object $command): self
    {
        return new self(\sprintf('%s was dispatched while another command is being handled. A follow-up change belongs to a reaction to an event, in a transaction of its own.', $command::class));
    }
}
