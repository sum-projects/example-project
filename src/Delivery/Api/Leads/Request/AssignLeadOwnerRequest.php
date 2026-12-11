<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

final readonly class AssignLeadOwnerRequest
{
    public function __construct(public string $ownerId)
    {
    }
}
