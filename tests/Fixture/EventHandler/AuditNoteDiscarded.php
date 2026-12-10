<?php declare(strict_types=1);

namespace App\Tests\Fixture\EventHandler;

use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Domain\NoteDiscarded;
use Doctrine\DBAL\Connection;

final readonly class AuditNoteDiscarded implements EventHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function __invoke(NoteDiscarded $event): void
    {
        $this->connection->executeStatement('INSERT INTO tests_audit (entry) VALUES (?)', ['discarded:'.$event->noteId]);
    }
}
