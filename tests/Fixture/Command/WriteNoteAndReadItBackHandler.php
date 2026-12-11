<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;
use App\Tests\Fixture\Domain\Note;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

final readonly class WriteNoteAndReadItBackHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
        private QueryBus $queries,
        private Connection $connection,
    ) {
    }

    public function __invoke(WriteNoteAndReadItBack $command): void
    {
        $this->entities->persist(Note::write($command->id, $command->text));
        $this->entities->flush();

        $view = $this->queries->ask(new FindNote($command->id), NoteView::class);

        $this->connection->executeStatement('INSERT INTO tests_audit (entry) VALUES (?)', ['seen:'.$view->text]);
    }
}
