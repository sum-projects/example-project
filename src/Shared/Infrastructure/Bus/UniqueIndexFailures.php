<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\Failure\Failure;
use Closure;

interface UniqueIndexFailures
{
    /**
     * @return array<non-empty-string, Closure(): Failure>
     */
    public function failures(): array;
}
