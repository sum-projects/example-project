<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

final readonly class NullableScalarsEvent
{
    public function __construct(
        public ?string $text,
        public ?int $count,
        public ?float $ratio,
        public ?bool $flag,
    ) {
    }
}
