<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;

final readonly class EditNoteAfterAnotherWriterHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
        private Connection $connection,
    ) {
    }

    public function __invoke(EditNoteAfterAnotherWriter $command): void
    {
        $note = $this->entities->find(Note::class, $command->id) ?? throw new RuntimeException('No such note.');
        $note->edit($command->text);
        $this->connection->executeStatement('UPDATE tests_note SET version = version + 1 WHERE id = ?', [$command->id]);
    }
}
