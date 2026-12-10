<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

/**
 * An integration event whose constructor parameter is not a property of its own.
 */
final readonly class NotPromotedEvent
{
    public string $id;

    public function __construct(string $id)
    {
        $this->id = strtolower($id);
    }
}
