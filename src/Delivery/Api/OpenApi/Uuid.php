<?php declare(strict_types=1);

namespace App\Delivery\Api\OpenApi;

final class Uuid
{
    public const string PATTERN = '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-8][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$';
    public const string EXAMPLE = '0193a1b2-0000-7000-8000-000000000000';
}
