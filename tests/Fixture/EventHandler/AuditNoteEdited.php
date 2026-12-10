<?php declare(strict_types=1);

namespace App\Tests\Fixture\EventHandler;

use App\Shared\Application\EventHandler;
use App\Tests\Fixture\Domain\NoteEdited;
use Doctrine\DBAL\Connection;

final readonly class AuditNoteEdited implements EventHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function __invoke(NoteEdited $event): void
    {
        $this->connection->executeStatement('INSERT INTO tests_audit (entry) VALUES (?)', ['edited:'.$event->text]);
    }
}
