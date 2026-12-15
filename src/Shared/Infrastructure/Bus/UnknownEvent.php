<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use LogicException;

final class UnknownEvent extends LogicException
{
    public static function of(object $event): self
    {
        return new self(\sprintf('%s is neither a domain event nor a registered integration event.', $event::class));
    }
}
