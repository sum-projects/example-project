<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Request;

use App\Delivery\Api\Resource\MoneyRequest;

final readonly class ChangeDealValueRequest
{
    public function __construct(public MoneyRequest $value)
    {
    }
}
