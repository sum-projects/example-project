<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandBus;
use App\Shared\Application\CommandHandler;

final readonly class WriteNoteFromHandlerHandler implements CommandHandler
{
    public function __construct(
        private CommandBus $commands,
    ) {
    }

    public function __invoke(WriteNoteFromHandler $command): void
    {
        $this->commands->dispatch(new WriteNote($command->id, $command->text));
    }
}
