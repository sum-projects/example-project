<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use LogicException;

final class IntegrationEventOutsideTransaction extends LogicException
{
    public static function of(object $event): self
    {
        return new self(\sprintf('%s is an integration event and can be published only inside a transaction.', $event::class));
    }
}
