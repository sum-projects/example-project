<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Command\WriteNote;

final readonly class DuplicateWriteNoteHandler implements CommandHandler
{
    public function __invoke(WriteNote $command): void
    {
    }
}
