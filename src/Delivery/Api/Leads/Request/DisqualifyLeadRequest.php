<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

final readonly class DisqualifyLeadRequest
{
    public function __construct(public string $reason)
    {
    }
}
