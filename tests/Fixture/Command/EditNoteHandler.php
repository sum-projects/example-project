<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use Doctrine\ORM\EntityManagerInterface;

final readonly class EditNoteHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    public function __invoke(EditNote $command): void
    {
        $this->entities->find(Note::class, $command->id)?->edit($command->text);
    }
}
