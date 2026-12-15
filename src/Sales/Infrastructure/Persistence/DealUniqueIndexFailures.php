<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence;

use App\Sales\Domain\Failure\DealAlreadyOpened;
use App\Shared\Infrastructure\Bus\UniqueIndexFailures;
use Override;

final readonly class DealUniqueIndexFailures implements UniqueIndexFailures
{
    #[Override]
    public function failures(): array
    {
        return [
            'deal_pkey' => DealAlreadyOpened::byAConcurrentOpening(...),
        ];
    }
}
