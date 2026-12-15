<?php declare(strict_types=1);

namespace App\Customers\Infrastructure\Persistence\Type;

use App\Customers\Domain\CustomerId;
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
