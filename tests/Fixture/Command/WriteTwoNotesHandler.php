<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use Doctrine\ORM\EntityManagerInterface;

final readonly class WriteTwoNotesHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    public function __invoke(WriteTwoNotes $command): void
    {
        $this->entities->persist(Note::write($command->firstId, 'first'));
        $this->entities->persist(Note::write($command->secondId, 'second'));
    }
}
