<?php declare(strict_types=1);

namespace App\Shared\Application\Failure;

final readonly class Violation
{
    public function __construct(
        public string $property,
        public string $message,
    ) {
    }
}
