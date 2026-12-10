<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use Doctrine\ORM\EntityManagerInterface;

final readonly class WriteAndEditNoteHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    public function __invoke(WriteAndEditNote $command): void
    {
        $note = Note::write($command->id, $command->text);
        $note->edit($command->editedText);
        $this->entities->persist($note);
    }
}
