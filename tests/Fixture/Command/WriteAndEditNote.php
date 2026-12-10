<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

final readonly class WriteAndEditNote
{
    public function __construct(
        public string $id,
        public string $text,
        public string $editedText,
    ) {
    }
}
