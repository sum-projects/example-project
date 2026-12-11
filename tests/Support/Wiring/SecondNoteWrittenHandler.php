<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Domain\NoteWritten;

final readonly class SecondNoteWrittenHandler implements EventHandler
{
    public function __invoke(NoteWritten $event): void
    {
    }
}
