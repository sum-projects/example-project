<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

final readonly class NoteView
{
    public function __construct(
        public string $id,
        public string $text,
        public bool $acknowledged,
    ) {
    }
}
