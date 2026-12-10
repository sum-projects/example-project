<?php declare(strict_types=1);

namespace App\Tests\Fixture\Event;

/**
 * An integration event with every scalar type the wire format knows, for the tests of the serializer.
 */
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
