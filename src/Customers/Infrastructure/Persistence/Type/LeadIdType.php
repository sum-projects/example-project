<?php declare(strict_types=1);

namespace App\Customers\Infrastructure\Persistence\Type;

use App\Customers\Domain\LeadId;
use App\Shared\Infrastructure\Persistence\Type\IdentifierType;
use Override;

final class LeadIdType extends IdentifierType
{
    #[Override]
    protected function identifierClass(): string
    {
        return LeadId::class;
    }
}
