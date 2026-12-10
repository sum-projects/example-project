<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Command\WriteNote;

/**
 * A second handler for a command that has one. It is never registered in the container of the
 * tests: a test of the wiring hands it to the compiler pass on its own.
 */
final readonly class DuplicateWriteNoteHandler implements CommandHandler
{
    public function __invoke(WriteNote $command): void
    {
    }
}
