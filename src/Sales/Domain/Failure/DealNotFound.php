<?php declare(strict_types=1);

namespace App\Sales\Domain\Failure;

use App\Sales\Domain\DealId;
use App\Shared\Domain\Failure\NotFound;

final class DealNotFound extends NotFound
{
    public const string CODE = 'deal-not-found';

    public static function withId(DealId $id): self
    {
        return new self(self::CODE, \sprintf('No deal has the identifier "%s".', $id->value));
    }
}
