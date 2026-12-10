<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;
use App\Tests\Fixture\Domain\Note;
use App\Tests\Fixture\Query\FindNoteAndLoseConnection;
use App\Tests\Fixture\Query\NoteView;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Changes an aggregate, then asks a query whose transaction cannot be rolled back.
 */
final readonly class WriteNoteAfterAQueryLostTheConnectionHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
        private QueryBus $queries,
    ) {
    }

    public function __invoke(WriteNoteAfterAQueryLostTheConnection $command): void
    {
        $this->entities->persist(Note::write($command->id, $command->text));

        $this->queries->ask(new FindNoteAndLoseConnection($command->id), NoteView::class);
    }
}
