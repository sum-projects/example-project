<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;
use App\Shared\Infrastructure\Bus\TransactionLost;
use App\Tests\Fixture\Domain\Note;
use App\Tests\Fixture\Query\FindNoteAndLoseConnection;
use App\Tests\Fixture\Query\NoteView;
use Doctrine\ORM\EntityManagerInterface;

final readonly class WriteNoteAfterSwallowingALostTransactionHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
        private QueryBus $queries,
    ) {
    }

    public function __invoke(WriteNoteAfterSwallowingALostTransaction $command): void
    {
        try {
            $this->queries->ask(new FindNoteAndLoseConnection($command->id), NoteView::class);
        } catch (TransactionLost) {
        }

        $this->entities->persist(Note::write($command->id, $command->text));
    }
}
