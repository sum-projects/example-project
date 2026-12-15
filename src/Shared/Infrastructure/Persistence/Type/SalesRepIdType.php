<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Type;

use App\Shared\Domain\SalesRepId;
use Override;

final class SalesRepIdType extends IdentifierType
{
    public const string NAME = 'sales_rep_id';

    #[Override]
    protected function identifierClass(): string
    {
        return SalesRepId::class;
    }
}
