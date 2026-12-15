<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;

final readonly class DiscardNoteHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    public function __invoke(DiscardNote $command): void
    {
        $note = $this->entities->find(Note::class, $command->id) ?? throw new RuntimeException('No such note.');
        $note->discard();
        $this->entities->remove($note);
    }
}
