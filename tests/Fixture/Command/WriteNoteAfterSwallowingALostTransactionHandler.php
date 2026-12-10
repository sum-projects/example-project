<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;
use App\Shared\Infrastructure\Bus\TransactionLost;
use App\Tests\Fixture\Domain\Note;
use App\Tests\Fixture\Query\FindNoteAndLoseConnection;
use App\Tests\Fixture\Query\NoteView;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Catches the failure that says the transaction is gone, and goes on changing an aggregate as if it were not.
 */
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
            // The handler carries on.
        }

        $this->entities->persist(Note::write($command->id, $command->text));
    }
}
