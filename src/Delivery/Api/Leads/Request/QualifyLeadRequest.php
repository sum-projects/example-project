<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

use App\Delivery\Api\Resource\MoneyRequest;

final readonly class QualifyLeadRequest
{
    public function __construct(public MoneyRequest $estimatedValue)
    {
    }
}
