<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

final readonly class AcknowledgeNoteHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
        private Connection $connection,
    ) {
    }

    public function __invoke(AcknowledgeNote $command): void
    {
        $this->entities->find(Note::class, $command->id)?->acknowledge();
        // Every run leaves a trace, so that a test can tell how often the command was handled.
        $this->connection->executeStatement('INSERT INTO tests_audit (entry) VALUES (?)', ['acknowledged:'.$command->id]);
    }
}
