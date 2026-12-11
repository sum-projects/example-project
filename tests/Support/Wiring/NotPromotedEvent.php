<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

final readonly class NotPromotedEvent
{
    public string $id;

    public function __construct(string $id)
    {
        $this->id = strtolower($id);
    }
}
