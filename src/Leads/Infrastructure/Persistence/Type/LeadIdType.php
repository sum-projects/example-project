<?php declare(strict_types=1);

namespace App\Leads\Infrastructure\Persistence\Type;

use App\Leads\Domain\LeadId;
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
