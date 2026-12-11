<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

final class ExtraPublicPropertyEvent
{
    public string $derived = 'x';

    public function __construct(public readonly string $id)
    {
    }
}
