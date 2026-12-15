<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Type;

use App\Sales\Domain\CustomerId;
use App\Shared\Infrastructure\Persistence\Type\IdentifierType;
use Override;

final class CustomerIdType extends IdentifierType
{
    #[Override]
    protected function identifierClass(): string
    {
        return CustomerId::class;
    }
}
