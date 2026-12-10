<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

final readonly class WriteTwoNotes
{
    public function __construct(
        public string $firstId,
        public string $secondId,
    ) {
    }
}
