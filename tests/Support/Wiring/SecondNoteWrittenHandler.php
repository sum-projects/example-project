<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Domain\NoteWritten;

/**
 * A second handler for a domain event, which is allowed.
 */
final readonly class SecondNoteWrittenHandler implements EventHandler
{
    public function __invoke(NoteWritten $event): void
    {
    }
}
