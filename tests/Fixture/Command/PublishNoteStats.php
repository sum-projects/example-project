<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

final readonly class PublishNoteStats
{
    public function __construct(
        public string $id,
        public float $ratio,
    ) {
    }
}
