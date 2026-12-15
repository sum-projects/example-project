<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;

final readonly class WriteNoteAndFailHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    public function __invoke(WriteNoteAndFail $command): never
    {
        $this->entities->persist(Note::write($command->id, $command->text));
        $this->entities->flush();

        throw new RuntimeException('The handler failed after saving.');
    }
}
