<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use Doctrine\ORM\EntityManagerInterface;

final readonly class WriteNoteHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    public function __invoke(WriteNote $command): void
    {
        $this->entities->persist(Note::write($command->id, $command->text));
    }
}
