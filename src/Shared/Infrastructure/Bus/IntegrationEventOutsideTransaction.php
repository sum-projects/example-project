<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

/**
 * An integration event is stored in the transaction of the change it announces (I3); without a
 * transaction there is nothing for it to be atomic with.
 */
final class IntegrationEventOutsideTransaction extends \LogicException
{
    public static function of(object $event): self
    {
        return new self(\sprintf('%s is an integration event and can be published only inside a transaction.', $event::class));
    }
}
