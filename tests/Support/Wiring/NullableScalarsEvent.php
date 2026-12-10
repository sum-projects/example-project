<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

/**
 * An integration event of nullable scalars only, which the wire format carries.
 */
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
