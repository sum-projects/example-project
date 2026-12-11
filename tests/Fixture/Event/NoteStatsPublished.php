<?php declare(strict_types=1);

namespace App\Tests\Fixture\Event;

final readonly class NoteStatsPublished
{
    public function __construct(
        public string $id,
        public int $count,
        public float $ratio,
        public bool $flag,
        public ?string $comment,
    ) {
    }
}
