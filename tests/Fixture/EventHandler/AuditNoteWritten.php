<?php declare(strict_types=1);

namespace App\Tests\Fixture\EventHandler;

use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Domain\NoteWritten;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;

final readonly class AuditNoteWritten implements EventHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function __invoke(NoteWritten $event): void
    {
        // What the audit sees tells where the handler runs: the note is already written, and the level is that of the command's transaction.
        $exists = Sql::int($this->connection, 'SELECT COUNT(*) FROM tests_note WHERE id = ?', [$event->noteId]);
        $this->connection->executeStatement('INSERT INTO tests_audit (entry) VALUES (?)', [\sprintf('written:%s:exists=%d:level=%d', $event->text, $exists, $this->connection->getTransactionNestingLevel())]);
    }
}
