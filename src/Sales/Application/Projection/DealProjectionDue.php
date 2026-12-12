<?php declare(strict_types=1);

namespace App\Sales\Application\Projection;

final readonly class DealProjectionDue
{
    public function __construct(public string $dealId)
    {
    }
}
